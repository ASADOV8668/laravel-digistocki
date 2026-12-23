"""Copy an existing authorized Windows Telethon session as a StringSession."""

from __future__ import annotations

import asyncio
import getpass
import os
import subprocess
from pathlib import Path

from telethon import TelegramClient
from telethon.sessions import StringSession


async def main() -> None:
    if os.name != "nt":
        raise SystemExit("Run this helper on the Windows computer holding the existing session.")
    root = Path(os.environ.get("LOCALAPPDATA", "")) / "DigiStockiTelegramBridge"
    session_path = root / "authorized-user"
    if not Path(f"{session_path}.session").is_file():
        raise SystemExit("The expected local Telethon session file was not found.")
    api_id = int(getpass.getpass("Telegram API ID (hidden): ").strip())
    api_hash = getpass.getpass("Telegram API hash (hidden): ").strip()
    client = TelegramClient(str(session_path), api_id, api_hash)
    try:
        await client.connect()
        if not await client.is_user_authorized():
            raise SystemExit("The existing local session is not authorized. No new login was attempted.")
        session_value = StringSession.save(client.session)
        subprocess.run(["clip.exe"], input=session_value, text=True, check=True)
        print("Authorized session copied to Windows clipboard. Paste it directly into Telerun's secret field, then clear the clipboard.")
    finally:
        await client.disconnect()


if __name__ == "__main__":
    asyncio.run(main())
