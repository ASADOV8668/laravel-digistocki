from __future__ import annotations

import json
import re
import time
import uuid
from pathlib import Path
from urllib.parse import urlsplit
from urllib.error import HTTPError, URLError
from urllib.request import Request, urlopen

from storage import MessageStore


def _http_error_summary(exc: HTTPError) -> str:
    status = f"HTTP Error {exc.code}: {exc.reason}"
    if exc.code != 422:
        return status

    try:
        payload = json.loads(exc.read(8192).decode("utf-8", errors="replace"))
    except (OSError, UnicodeError, json.JSONDecodeError):
        return status
    finally:
        exc.close()
    if not isinstance(payload, dict):
        return status

    details = []
    errors = payload.get("errors")
    if isinstance(errors, dict):
        for field, messages in list(errors.items())[:8]:
            if not isinstance(field, str):
                continue
            if isinstance(messages, list):
                safe_messages = [message.strip() for message in messages if isinstance(message, str) and message.strip()]
            elif isinstance(messages, str) and messages.strip():
                safe_messages = [messages.strip()]
            else:
                safe_messages = []
            if safe_messages:
                details.append(f"{field}: {'; '.join(safe_messages[:2])}")
    if not details and isinstance(payload.get("message"), str):
        message = payload["message"].strip()
        if message:
            details.append(message)

    if not details:
        return status
    # Laravel validation responses contain field names and rule messages. Bound
    # their size so unexpected HTML or oversized responses never flood Telerun logs.
    detail = " | ".join(details).replace("\r", " ").replace("\n", " ")[:700]
    return f"{status} ({detail})"


def _safe_endpoint(url: str) -> str:
    """Return the configured endpoint without credentials, query, or fragment."""
    try:
        parts = urlsplit(url)
        if parts.scheme not in {"http", "https"} or not parts.hostname:
            return "configured-endpoint"
        host = parts.hostname
        if parts.port is not None:
            host = f"{host}:{parts.port}"
        safe_segments = [
            "[redacted]" if len(segment) >= 32 and re.fullmatch(r"[A-Za-z0-9_-]+", segment) else segment
            for segment in parts.path.split("/")
        ]
        safe_path = "/".join(safe_segments) or "/"
        return f"{parts.scheme}://{host}{safe_path}"
    except ValueError:
        return "configured-endpoint"


def _http_success_summary(status: int, body: bytes, content_type: str, route_ack: str) -> str:
    """Return bounded response metadata and known counts, never the raw body."""
    media_type = content_type.split(";", 1)[0].strip().lower()
    if not re.fullmatch(r"[a-z0-9.+-]+/[a-z0-9.+-]+", media_type):
        media_type = "unknown"
    metadata = (
        f"HTTP {status}; content_type={media_type}; "
        f"body_bytes={len(body)}; route_ack={'present' if route_ack else 'missing'}"
    )
    try:
        payload = json.loads(body.decode("utf-8"))
    except (UnicodeError, json.JSONDecodeError):
        return f"{metadata}; response_fields=unavailable"
    if not isinstance(payload, dict):
        return f"{metadata}; response_fields=unavailable"

    fields = ("accepted", "created", "media_received", "media_stored", "media_backfilled")
    values = []
    for field in fields:
        value = payload.get(field)
        values.append(f"{field}={value if isinstance(value, int) and not isinstance(value, bool) else 'unknown'}")
    return f"{metadata}; " + ", ".join(values)


def _accepted_count(response, body: bytes) -> int | None:
    try:
        payload = json.loads(body.decode("utf-8"))
    except (UnicodeError, json.JSONDecodeError):
        payload = None
    accepted = payload.get("accepted") if isinstance(payload, dict) else None
    if isinstance(accepted, int) and not isinstance(accepted, bool):
        return accepted

    headers = getattr(response, "headers", {})
    route_ack = headers.get("X-DigiStocki-Ingest-Ack", "") if hasattr(headers, "get") else ""
    match = re.fullmatch(r"v1;\s*accepted=(\d+)", str(route_ack).strip(), re.IGNORECASE)
    return int(match.group(1)) if match else None


def fetch_authorized_channels(url: str, token: str, timeout: int = 20) -> tuple[str, ...]:
    request = Request(url, method="GET", headers={
        "Authorization": f"Bearer {token}",
        "Accept": "application/json",
    })
    with urlopen(request, timeout=timeout) as response:
        if not 200 <= response.status < 300:
            raise RuntimeError(f"Channel registry API returned HTTP {response.status}")
        payload = json.loads(response.read().decode("utf-8"))

    if not isinstance(payload, dict) or not isinstance(payload.get("channels"), list):
        raise RuntimeError("Channel registry API returned an invalid response")

    channels = []
    for item in payload["channels"]:
        if not isinstance(item, dict) or not isinstance(item.get("channel_username"), str):
            raise RuntimeError("Channel registry API returned an invalid channel")
        channel = item["channel_username"].strip().lstrip("@").lower()
        if not re.fullmatch(r"[a-z0-9_]{5,32}", channel):
            raise RuntimeError("Channel registry API returned an invalid channel username")
        channels.append(channel)
    return tuple(dict.fromkeys(channels))


def resolve_channels(
    registry_url: str | None,
    token: str | None,
) -> tuple[str, ...]:
    if not registry_url or not token:
        print("DigiStocki channel registry API is not configured; no Telegram channels will be polled.")
        return ()

    try:
        channels = fetch_authorized_channels(registry_url, token)
    except HTTPError as exc:
        # HTTPError subclasses URLError, so catch it first to distinguish an
        # authentication/configuration response from a network failure. Never
        # include response bodies or request headers because they can contain
        # sensitive information.
        print(f"Store channel sync failed (HTTP {exc.code}); no Telegram channels will be polled this run.")
        return ()
    except URLError as exc:
        print(
            "Store channel sync failed (network error: "
            f"{type(exc.reason).__name__}); no Telegram channels will be polled this run."
        )
        return ()
    except Exception as exc:
        print(f"Store channel sync failed ({type(exc).__name__}); no Telegram channels will be polled this run.")
        return ()

    print(f"Loaded {len(channels)} authorized store channel(s) from DigiStocki.")
    return channels


def deliver_pending(
    store: MessageStore,
    url: str | None,
    token: str | None,
    attempts: int = 3,
    allowed_channels: tuple[str, ...] | None = None,
) -> int:
    if not url or not token:
        print("Site API is not configured; messages remain in the durable local queue.")
        return 0
    delivered = 0
    allowed = {channel.strip().lstrip("@").lower() for channel in allowed_channels} if allowed_channels is not None else None
    skipped = 0
    for item in store.queued():
        if allowed is not None and item["channel_username"].strip().lstrip("@").lower() not in allowed:
            skipped += 1
            continue
        payload = {"messages": [{
            "channel_id": item["channel_id"],
            "channel_username": item["channel_username"],
            "message_id": item["message_id"],
            "date_utc": item["published_at"],
            "text": item["text"],
        }]}
        media_items = list(item.get("media_items") or [])
        if not media_items and item.get("video_path"):
            media_items = [{
                "path": item["video_path"],
                "name": item.get("video_original_name") or Path(item["video_path"]).name,
                "mime_type": item.get("video_mime_type") or "video/mp4",
                "size_bytes": item.get("video_size_bytes") or 0,
            }]
        if media_items:
            if len(media_items) > 10:
                store.failed(item["channel_id"], item["message_id"], "Message contains more than 10 media items")
                continue
            files = []
            total_bytes = 0
            invalid = False
            allowed = {"image/jpeg", "image/png", "image/webp", "image/gif",
                       "video/mp4", "video/quicktime", "video/webm", "video/x-m4v"}
            for entry in media_items:
                media_path = Path(entry.get("path", ""))
                mime_type = entry.get("mime_type", "")
                if not media_path.is_file() or mime_type not in allowed:
                    invalid = True
                    break
                data = media_path.read_bytes()
                if len(data) > 50 * 1024 * 1024 or (mime_type.startswith("image/") and len(data) > 10 * 1024 * 1024):
                    invalid = True
                    break
                total_bytes += len(data)
                if total_bytes > 50 * 1024 * 1024:
                    invalid = True
                    break
                name = re.sub(r"[^A-Za-z0-9._-]", "_", entry.get("name") or media_path.name)[:120]
                files.append((name or media_path.name, mime_type, data))
            if invalid:
                store.failed(item["channel_id"], item["message_id"], "Media file missing or exceeds review-queue limits")
                continue
            boundary = "----DigiStocki" + uuid.uuid4().hex
            # The Laravel multipart endpoint expects the `messages` field to
            # decode directly to the list, unlike the JSON request where it is
            # wrapped in an outer {"messages": [...]} object.
            metadata = json.dumps(payload["messages"], ensure_ascii=False).encode("utf-8")
            chunks = [
                f"--{boundary}\r\nContent-Disposition: form-data; name=\"messages\"\r\nContent-Type: application/json; charset=utf-8\r\n\r\n".encode(),
                metadata,
            ]
            for safe_name, mime_type, data in files:
                chunks.extend([
                    f"\r\n--{boundary}\r\nContent-Disposition: form-data; name=\"media[]\"; filename=\"{safe_name}\"\r\nContent-Type: {mime_type}\r\n\r\n".encode(),
                    data,
                ])
            chunks.append(f"\r\n--{boundary}--\r\n".encode())
            body = b"".join(chunks)
            content_type = f"multipart/form-data; boundary={boundary}"
        else:
            body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
            content_type = "application/json"
        for attempt in range(attempts):
            request = Request(url, data=body, method="POST", headers={
                "Authorization": f"Bearer {token}", "Content-Type": content_type,
                "Accept": "application/json",
                "Idempotency-Key": f"telegram:{item['channel_id']}:{item['message_id']}",
            })
            try:
                with urlopen(request, timeout=20) as response:
                    if 200 <= response.status < 300:
                        response_body = response.read(16 * 1024)
                        headers = getattr(response, "headers", {})
                        content_type = headers.get("Content-Type", "") if hasattr(headers, "get") else ""
                        route_ack = headers.get("X-DigiStocki-Ingest-Ack", "") if hasattr(headers, "get") else ""
                        summary = _http_success_summary(response.status, response_body, str(content_type), str(route_ack))
                        response_url = response.geturl() if hasattr(response, "geturl") else url
                        response_endpoint = _safe_endpoint(response_url)
                        configured_endpoint = _safe_endpoint(url)
                        summary += (
                            f"; redirect={'yes' if response_endpoint != configured_endpoint else 'no'}"
                            f"; response_endpoint={response_endpoint}"
                        )
                        accepted = _accepted_count(response, response_body)
                        if accepted != 1:
                            raise RuntimeError(f"API success was not confirmed ({summary})")
                        store.delivered(item["channel_id"], item["message_id"])
                        delivered += 1
                        print(
                            f"Delivery response for {item['channel_username']}:{item['message_id']}: {summary}; "
                            f"sent_media={len(media_items)}",
                            flush=True,
                        )
                        break
                    raise RuntimeError(f"API returned HTTP {response.status}")
            except HTTPError as exc:
                summary = _http_error_summary(exc)
                if attempt + 1 == attempts:
                    store.failed(item["channel_id"], item["message_id"], summary)
                    print(f"Delivery deferred for {item['channel_username']}:{item['message_id']}: {summary}")
                else:
                    time.sleep(2 ** attempt)
            except (URLError, TimeoutError, RuntimeError) as exc:
                if attempt + 1 == attempts:
                    store.failed(item["channel_id"], item["message_id"], str(exc))
                    print(f"Delivery deferred for {item['channel_username']}:{item['message_id']}: {exc}")
                else:
                    time.sleep(2 ** attempt)
    if skipped:
        print(f"Skipped {skipped} queued message(s) from channels not currently authorized by DigiStocki.")
    return delivered
