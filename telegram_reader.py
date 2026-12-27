from __future__ import annotations

import getpass
import mimetypes
import sys
import uuid
from datetime import timezone
from pathlib import Path

from storage import MessageStore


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
            async for message in client.iter_messages(entity, min_id=cursor, reverse=True):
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
                    }
                    item.setdefault("media_items", []).append(media_item)
                    media_messages += 1
                    media_files += 1
                    if is_video:
                        item.update({"video_path": media_item["path"], "video_original_name": media_item["name"],
                                     "video_mime_type": mime_type, "video_size_bytes": actual_size})
                elif not text.strip():
                    continue
                added += int(store.add(item))
            print(f"@{username}: stored {added} new message(s), {media_messages} with media ({media_files} file(s)).")
            total += added
        except Exception as exc:
            # One inaccessible channel must not prevent the remaining channels
            # from being checked. Keep exception text out of logs because it
            # can contain private identifiers or request details.
            print(f"@{channel.lstrip('@')}: channel check failed ({type(exc).__name__}); continuing.")
    return total
