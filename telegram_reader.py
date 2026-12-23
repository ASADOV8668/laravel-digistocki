from __future__ import annotations

import getpass
import sys
from datetime import timezone

from storage import MessageStore


async def authorize(client: TelegramClient, phone: str | None) -> None:
    from telethon.errors import SessionPasswordNeededError

    await client.connect()
    if await client.is_user_authorized():
        return
    if not sys.stdin.isatty():
        raise RuntimeError(
            "Telegram session is not authorized and this run has no interactive input. "
            "Authorize locally and set TELEGRAM_SESSION_STRING as a Telerun secret."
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
    backfill_channel: str | None = None,
    backfill_limit: int = 0,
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
                if backfill_limit and backfill_channel and username.lower() == backfill_channel.lower():
                    added = 0
                    async for message in client.iter_messages(entity, limit=backfill_limit, reverse=True):
                        when = message.date
                        if when.tzinfo is None:
                            when = when.replace(tzinfo=timezone.utc)
                        else:
                            when = when.astimezone(timezone.utc)
                        item = {
                            "channel_id": channel_id,
                            "channel_username": username,
                            "message_id": int(message.id),
                            "published_at": when.isoformat(timespec="seconds"),
                            "text": message.message or "",
                        }
                        added += int(store.add(item))
                    if added == 0:
                        store.initialize_cursor(channel_id, latest_id)
                    print(f"@{username}: backfill test stored {added} message(s), limit {backfill_limit}.")
                    total += added
                    continue
                store.initialize_cursor(channel_id, latest_id)
                print(f"Initialized @{username} at message {latest_id}; old posts skipped.")
                continue
            added = 0
            async for message in client.iter_messages(entity, min_id=cursor, reverse=True):
                when = message.date
                if when.tzinfo is None:
                    when = when.replace(tzinfo=timezone.utc)
                else:
                    when = when.astimezone(timezone.utc)
                item = {"channel_id": channel_id, "channel_username": username, "message_id": int(message.id),
                        "published_at": when.isoformat(timespec="seconds"), "text": message.message or ""}
                added += int(store.add(item))
            print(f"@{username}: stored {added} new message(s).")
            total += added
        except Exception as exc:
            # One inaccessible channel must not prevent the remaining channels
            # from being checked. Keep exception text out of logs because it
            # can contain private identifiers or request details.
            print(f"@{channel.lstrip('@')}: channel check failed ({type(exc).__name__}); continuing.")
    return total
