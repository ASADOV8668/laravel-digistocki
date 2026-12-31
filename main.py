from __future__ import annotations

import argparse
import asyncio

from telethon import TelegramClient
from telethon.sessions import StringSession

from api_client import deliver_pending, resolve_channels
from config import Config
from diagnostics import safe_failure_reason
from storage import MessageStore
from telegram_reader import authorize, poll_channels, restore_missing_queued_media


class PollStageFailure(RuntimeError):
    """Failure with a deliberately sanitized stage and reason for Telerun logs."""

    def __init__(self, stage: str, reason: str) -> None:
        super().__init__(f"stage={stage} reason={reason}")
        self.stage = stage
        self.reason = reason


async def run(authorize_only: bool = False) -> None:
    try:
        config = Config.from_env()
    except Exception as exc:
        raise PollStageFailure("configuration", safe_failure_reason("configuration", exc)) from None
    try:
        store = MessageStore(config.database_path)
        session = StringSession(config.session_string) if config.session_string else str(config.session_path)
        client = TelegramClient(session, config.api_id, config.api_hash)
    except Exception as exc:
        raise PollStageFailure("startup_setup", safe_failure_reason("startup_setup", exc)) from None
    try:
        try:
            await authorize(client, config.phone)
        except Exception as exc:
            raise PollStageFailure("telegram_authorization", safe_failure_reason("telegram_authorization", exc)) from None
        if authorize_only:
            print(f"Telegram session saved at configured persistent path: {config.session_path}")
            return
        channels = resolve_channels(
            config.channels_api_url,
            config.api_token,
        )
        if not channels:
            print("No authorized store channels are available; no Telegram channels will be polled.")
        count = await poll_channels(
            client,
            channels,
            store,
        )
        await restore_missing_queued_media(client, channels, store)
        sent = deliver_pending(
            store,
            config.api_url,
            config.api_token,
            allowed_channels=channels,
        )
        try:
            removed_files, reclaimed_bytes = store.cleanup_media(config.media_orphan_retention_hours)
            if removed_files:
                reclaimed_mib = reclaimed_bytes / (1024 * 1024)
                print(
                    f"Persistent media cleanup: removed {removed_files} file(s), "
                    f"reclaimed {reclaimed_mib:.2f} MiB; queued media was preserved.",
                    flush=True,
                )
        except Exception as exc:
            print(
                f"Persistent media cleanup failed (error_type={type(exc).__name__}); "
                "will retry next poll.",
                flush=True,
            )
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
