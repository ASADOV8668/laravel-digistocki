from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path


def _load_local_env() -> None:
    env_file = Path(__file__).with_name(".env")
    if not env_file.is_file():
        return
    for line in env_file.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        os.environ.setdefault(key.strip(), value.strip().strip("\"'"))


def _required(name: str) -> str:
    value = os.getenv(name, "").strip()
    if not value:
        raise RuntimeError(f"Required environment variable is missing: {name}")
    return value


@dataclass(frozen=True)
class Config:
    api_id: int
    api_hash: str
    phone: str | None
    session_string: str | None
    session_path: Path
    database_path: Path
    channels: tuple[str, ...]
    backfill_channel: str | None
    backfill_limit: int
    api_url: str | None
    api_token: str | None

    @classmethod
    def from_env(cls) -> "Config":
        _load_local_env()
        try:
            api_id = int(_required("TELEGRAM_API_ID"))
        except ValueError as exc:
            raise RuntimeError("TELEGRAM_API_ID must be an integer") from exc
        data_dir = Path(os.getenv("DATA_DIR", "./data")).expanduser().resolve()
        data_dir.mkdir(parents=True, exist_ok=True)
        session_path = Path(os.getenv("TELEGRAM_SESSION_PATH", str(data_dir / "telegram-user"))).expanduser()
        db_path = Path(os.getenv("DATABASE_PATH", str(data_dir / "messages.sqlite3"))).expanduser()
        raw_channels = os.getenv("TELEGRAM_CHANNELS", "bamatelll")
        channels = tuple(dict.fromkeys(c.strip().lstrip("@") for c in raw_channels.split(",") if c.strip()))
        if not channels or len(channels) > 50:
            raise RuntimeError("Configure between 1 and 50 comma-separated Telegram channels")
        for channel in channels:
            if not channel.replace("_", "").isalnum():
                raise RuntimeError(f"Invalid channel username: {channel}")
        backfill_channel = os.getenv("TELEGRAM_BACKFILL_CHANNEL", "").strip().lstrip("@") or None
        raw_backfill_limit = os.getenv("TELEGRAM_BACKFILL_LIMIT", "0").strip()
        try:
            backfill_limit = int(raw_backfill_limit)
        except ValueError as exc:
            raise RuntimeError("TELEGRAM_BACKFILL_LIMIT must be an integer from 0 to 10") from exc
        if not 0 <= backfill_limit <= 10:
            raise RuntimeError("TELEGRAM_BACKFILL_LIMIT must be an integer from 0 to 10")
        if backfill_limit and not backfill_channel:
            raise RuntimeError("Set TELEGRAM_BACKFILL_CHANNEL when enabling a backfill limit")
        if backfill_channel and backfill_channel.lower() not in {channel.lower() for channel in channels}:
            raise RuntimeError("TELEGRAM_BACKFILL_CHANNEL must also be listed in TELEGRAM_CHANNELS")
        if backfill_channel and not backfill_channel.replace("_", "").isalnum():
            raise RuntimeError(f"Invalid backfill channel username: {backfill_channel}")
        api_url = os.getenv("DIGISTOCKI_API_URL", "").strip() or None
        api_token = os.getenv("DIGISTOCKI_API_TOKEN", "").strip() or None
        if bool(api_url) != bool(api_token):
            raise RuntimeError("Set both DIGISTOCKI_API_URL and DIGISTOCKI_API_TOKEN, or leave both empty")
        return cls(
            api_id=api_id,
            api_hash=_required("TELEGRAM_API_HASH"),
            phone=os.getenv("TELEGRAM_PHONE", "").strip() or None,
            session_string=os.getenv("TELEGRAM_SESSION_STRING", "").strip() or None,
            session_path=session_path,
            database_path=db_path,
            channels=channels,
            backfill_channel=backfill_channel,
            backfill_limit=backfill_limit,
            api_url=api_url,
            api_token=api_token,
        )
