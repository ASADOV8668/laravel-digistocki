from __future__ import annotations

import argparse
import asyncio

from telethon import TelegramClient
from telethon.sessions import StringSession

from api_client import deliver_pending
from config import Config
from storage import MessageStore
from telegram_reader import authorize, poll_channels


async def run(authorize_only: bool = False) -> None:
    config = Config.from_env()
    store = MessageStore(config.database_path)
    session = StringSession(config.session_string) if config.session_string else str(config.session_path)
    client = TelegramClient(session, config.api_id, config.api_hash)
    try:
        await authorize(client, config.phone)
        if authorize_only:
            print(f"Telegram session saved at configured persistent path: {config.session_path}")
            return
        channels = config.channels
        if config.backfill_channel and config.backfill_channel.lower() not in {
            channel.lower() for channel in channels
        }:
            channels = (*channels, config.backfill_channel)
        count = await poll_channels(
            client,
            channels,
            store,
            backfill_channel=config.backfill_channel,
            backfill_limit=config.backfill_limit,
        )
        sent = deliver_pending(store, config.api_url, config.api_token)
        print(f"Run complete: {count} new message(s), {sent} delivered, {store.queued_count()} queued.")
    finally:
        if client.is_connected():
            await client.disconnect()


def main() -> None:
    parser = argparse.ArgumentParser(description="One-shot Telegram channel poller for cron")
    parser.add_argument("--authorize", action="store_true", help="Authorize the Telegram account once, then exit")
    parser.add_argument("--queue-status", action="store_true")
    args = parser.parse_args()
    if args.queue_status:
        print(f"Queued: {MessageStore(Config.from_env().database_path).queued_count()}")
        return
    asyncio.run(run(authorize_only=args.authorize))


if __name__ == "__main__":
    main()
