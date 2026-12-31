from __future__ import annotations

import getpass
import mimetypes
import re
import sys
import uuid
from datetime import timezone
from pathlib import Path

from storage import MessageStore


_MEDIA_MESSAGE_ID = re.compile(r"^\d+-(\d+)-[0-9a-f]{32}\.[A-Za-z0-9]+$")


async def restore_missing_queued_media(
    client: TelegramClient,
    channels: tuple[str, ...],
    store: MessageStore,
    limit: int = 200,
) -> tuple[int, int]:
    """Re-download missing queued attachments from their original Telegram posts."""
    allowed = {channel.strip().lstrip("@").lower() for channel in channels}
    pending = store.queued(limit=limit, allowed_channels=channels)
    media_root = store.media_directory.resolve()
    entities: dict[str, object | None] = {}
    checked = restored = 0

    for item in pending:
        channel = str(item.get("channel_username", "")).strip().lstrip("@").lower()
        if channel not in allowed:
            continue
        for media in item.get("media_items", []):
            path = Path(media.get("path", ""))
            if path.is_file():
                continue
            checked += 1
            if not path.resolve().is_relative_to(media_root):
                print(f"Queued media repair deferred for {channel}:{item['message_id']}: path_outside_media_store.", flush=True)
                continue

            source_id = media.get("telegram_message_id")
            if not source_id:
                match = _MEDIA_MESSAGE_ID.match(path.name)
                source_id = int(match.group(1)) if match else None
            if not isinstance(source_id, int) or source_id < 1:
                print(f"Queued media repair deferred for {channel}:{item['message_id']}: source_message_id_unavailable.", flush=True)
                continue

            if channel not in entities:
                try:
                    entities[channel] = await client.get_entity(channel)
                except Exception as exc:
                    entities[channel] = None
                    print(f"Queued media repair deferred for @{channel}: channel_lookup_failed ({type(exc).__name__}).", flush=True)
            entity = entities[channel]
            if entity is None:
                continue

            try:
                source = await client.get_messages(entity, ids=source_id)
                if not source or not getattr(source, "media", None):
                    raise RuntimeError("telegram_media_unavailable")
                mime_type = str(media.get("mime_type") or getattr(getattr(source, "file", None), "mime_type", ""))
                per_item_limit = 10 * 1024 * 1024 if mime_type.startswith("image/") else 50 * 1024 * 1024
                advertised_size = getattr(getattr(source, "file", None), "size", None)
                if advertised_size is not None and advertised_size > per_item_limit:
                    raise RuntimeError("media_exceeds_size_limit")
                path.parent.mkdir(parents=True, exist_ok=True)
                downloaded = await client.download_media(source, file=str(path))
                if not downloaded or not path.is_file():
                    raise RuntimeError("telegram_download_empty")
                if path.stat().st_size > per_item_limit:
                    path.unlink(missing_ok=True)
                    raise RuntimeError("media_exceeds_size_limit")
                restored += 1
                print(f"Queued media restored for {channel}:{item['message_id']}: source_message_id={source_id}.", flush=True)
            except Exception as exc:
                path.unlink(missing_ok=True)
                print(
                    f"Queued media repair deferred for {channel}:{item['message_id']}: "
                    f"source_message_id={source_id}; reason={type(exc).__name__}.",
                    flush=True,
                )

    if checked:
        print(f"Queued media repair summary: missing={checked}; restored={restored}; still_missing={checked - restored}.", flush=True)
    return checked, restored


async def authorize(client: TelegramClient, phone: str | None) -> None:
    from telethon.errors import SessionPasswordNeededError

    await client.connect()
    if await client.is_user_authorized():
        return
    if not sys.stdin.isatty():
        raise RuntimeError(
            "Telegram session is not authorized and this run has no interactive input. "
            "Authorize locally and set TELEGRAM_STRING_SESSION as a Telerun secret."
        )
    if not phone:
        raise RuntimeError("Set TELEGRAM_PHONE for the one-time interactive authorization step.")
    sent = await client.send_code_request(phone)
    code = getpass.getpass("Telegram login code (hidden): ").strip()
    try:
        await client.sign_in(phone=phone, code=code, phone_code_hash=sent.phone_code_hash)
    except SessionPasswordNeededError:
        await client.sign_in(password=getpass.getpass("Telegram 2-step password: "))
    client.session.save()


async def poll_channels(
    client: TelegramClient,
    channels: tuple[str, ...],
    store: MessageStore,
) -> int:
    total = 0
    for channel in channels:
        uncommitted_media_paths: list[Path] = []
        try:
            entity = await client.get_entity(channel)
            channel_id = int(entity.id)
            username = (getattr(entity, "username", None) or channel).lstrip("@")
            latest = await client.get_messages(entity, limit=1)
            latest_id = int(latest[0].id) if latest else 0
            cursor = store.cursor(channel_id)
            if cursor is None:
                store.initialize_cursor(channel_id, latest_id)
                print(f"Initialized @{username} at message {latest_id}; old posts skipped.")
                continue
            added = 0
            media_messages = 0
            media_files = 0
            pending_album: dict | None = None
            pending_album_id: int | None = None

            def save_item(item: dict) -> int:
                paths = []
                for media in item.get("media_items", []):
                    path = Path(media["path"])
                    if not path.is_absolute():
                        path = store.path.parent / path
                    paths.append(path)
                inserted = int(store.add(item))
                for path in paths:
                    if path in uncommitted_media_paths:
                        uncommitted_media_paths.remove(path)
                return inserted

            async for message in client.iter_messages(entity, min_id=cursor, reverse=True):
                album_id = getattr(message, "grouped_id", None)
                if pending_album is not None and album_id != pending_album_id:
                    added += save_item(pending_album)
                    pending_album = None
                    pending_album_id = None

                when = message.date
                if when.tzinfo is None:
                    when = when.replace(tzinfo=timezone.utc)
                else:
                    when = when.astimezone(timezone.utc)
                text = message.message or ""
                item = {"channel_id": channel_id, "channel_username": username, "message_id": int(message.id),
                        "published_at": when.isoformat(timespec="seconds"), "text": text}
                telegram_file = getattr(message, "file", None)
                mime_type = getattr(telegram_file, "mime_type", None)
                is_video = bool(getattr(message, "video", None)) or bool(mime_type and mime_type.startswith("video/"))
                is_image = bool(getattr(message, "photo", None)) or bool(mime_type and mime_type.startswith("image/"))
                if is_video or is_image:
                    mime_type = mime_type or ("video/mp4" if is_video else "image/jpeg")
                    advertised_size = getattr(telegram_file, "size", None)
                    per_item_limit = 10 * 1024 * 1024 if is_image else 50 * 1024 * 1024
                    if advertised_size is not None and advertised_size > per_item_limit:
                        raise RuntimeError("Telegram media exceeds the review-queue size limit")
                    extension = mimetypes.guess_extension(mime_type) or (".mp4" if is_video else ".jpg")
                    # A unique download path prevents a replayed Telegram message
                    # from overwriting media already referenced by the durable queue.
                    filename = f"{channel_id}-{int(message.id)}-{uuid.uuid4().hex}{extension}"
                    target = store.media_directory / filename
                    downloaded = await client.download_media(message, file=str(target))
                    if not downloaded or not target.is_file():
                        raise RuntimeError("Telegram media download did not produce a local file")
                    actual_size = target.stat().st_size
                    if actual_size > per_item_limit:
                        target.unlink(missing_ok=True)
                        raise RuntimeError("Telegram media exceeds the review-queue size limit")
                    media_item = {
                        "path": str(target.relative_to(store.path.parent)),
                        "name": getattr(telegram_file, "name", None) or filename,
                        "mime_type": mime_type,
                        "size_bytes": actual_size,
                        "telegram_message_id": int(message.id),
                    }
                    uncommitted_media_paths.append(target)
                    item.setdefault("media_items", []).append(media_item)
                    media_messages += 1
                    media_files += 1
                    if is_video:
                        item.update({"video_path": media_item["path"], "video_original_name": media_item["name"],
                                     "video_mime_type": mime_type, "video_size_bytes": actual_size})
                elif not text.strip():
                    continue

                if album_id is not None:
                    if pending_album is None:
                        pending_album = item
                        pending_album_id = album_id
                        pending_album["cursor_message_id"] = int(message.id)
                    else:
                        pending_album["cursor_message_id"] = int(message.id)
                        if not pending_album["text"] and item["text"]:
                            pending_album["text"] = item["text"]
                        pending_album.setdefault("media_items", []).extend(item.get("media_items", []))
                        if not pending_album.get("video_path") and item.get("video_path"):
                            for key in ("video_path", "video_original_name", "video_mime_type", "video_size_bytes"):
                                pending_album[key] = item[key]
                else:
                    added += save_item(item)

            if pending_album is not None:
                added += save_item(pending_album)
            print(f"@{username}: stored {added} new message(s), {media_messages} with media ({media_files} file(s)).")
            total += added
        except Exception as exc:
            for path in uncommitted_media_paths:
                path.unlink(missing_ok=True)
            # One inaccessible channel must not prevent the remaining channels
            # from being checked. Keep exception text out of logs because it
            # can contain private identifiers or request details.
            print(f"@{channel.lstrip('@')}: channel check failed ({type(exc).__name__}); continuing.")
    return total
