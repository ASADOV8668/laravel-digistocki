from __future__ import annotations

import json
import mimetypes
import re
import time
import uuid
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.request import Request, urlopen

from storage import MessageStore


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
        video_path = item.get("video_path")
        if video_path:
            video = Path(video_path)
            if not video.is_file() or video.stat().st_size > 50 * 1024 * 1024:
                store.failed(item["channel_id"], item["message_id"], "Video file missing or exceeds 50 MB")
                continue
            boundary = "----DigiStocki" + uuid.uuid4().hex
            mime_type = item.get("video_mime_type") or mimetypes.guess_type(video.name)[0] or "video/mp4"
            safe_name = re.sub(r"[^A-Za-z0-9._-]", "_", item.get("video_original_name") or video.name)[:120]
            metadata = json.dumps(payload, ensure_ascii=False).encode("utf-8")
            chunks = [
                f"--{boundary}\r\nContent-Disposition: form-data; name=\"messages\"\r\nContent-Type: application/json; charset=utf-8\r\n\r\n".encode(),
                metadata,
                f"\r\n--{boundary}\r\nContent-Disposition: form-data; name=\"video\"; filename=\"{safe_name}\"\r\nContent-Type: {mime_type}\r\n\r\n".encode(),
                video.read_bytes(),
                f"\r\n--{boundary}--\r\n".encode(),
            ]
            body = b"".join(chunks)
            content_type = f"multipart/form-data; boundary={boundary}"
        else:
            body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
            content_type = "application/json"
        for attempt in range(attempts):
            request = Request(url, data=body, method="POST", headers={
                "Authorization": f"Bearer {token}", "Content-Type": content_type,
                "Idempotency-Key": f"telegram:{item['channel_id']}:{item['message_id']}",
            })
            try:
                with urlopen(request, timeout=20) as response:
                    if 200 <= response.status < 300:
                        store.delivered(item["channel_id"], item["message_id"])
                        delivered += 1
                        break
                    raise RuntimeError(f"API returned HTTP {response.status}")
            except (HTTPError, URLError, TimeoutError, RuntimeError) as exc:
                if attempt + 1 == attempts:
                    store.failed(item["channel_id"], item["message_id"], str(exc))
                    print(f"Delivery deferred for {item['channel_username']}:{item['message_id']}: {exc}")
                else:
                    time.sleep(2 ** attempt)
    if skipped:
        print(f"Skipped {skipped} queued message(s) from channels not currently authorized by DigiStocki.")
    return delivered
