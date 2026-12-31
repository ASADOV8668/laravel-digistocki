from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path
from urllib.parse import urlsplit, urlunsplit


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
    api_url: str | None
    api_token: str | None
    channels_api_url: str | None
    media_orphan_retention_hours: int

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
        api_url = os.getenv("DIGISTOCKI_API_URL", "").strip() or None
        api_token = os.getenv("DIGISTOCKI_API_TOKEN", "").strip() or None
        if bool(api_url) != bool(api_token):
            raise RuntimeError("Set both DIGISTOCKI_API_URL and DIGISTOCKI_API_TOKEN, or leave both empty")
        channels_api_url = os.getenv("DIGISTOCKI_CHANNELS_API_URL", "").strip() or None
        try:
            media_orphan_retention_hours = int(os.getenv("MEDIA_ORPHAN_RETENTION_HOURS", "24"))
        except ValueError as exc:
            raise RuntimeError("MEDIA_ORPHAN_RETENTION_HOURS must be a non-negative integer") from exc
        if media_orphan_retention_hours < 0:
            raise RuntimeError("MEDIA_ORPHAN_RETENTION_HOURS must be a non-negative integer")
        if channels_api_url is None and api_url:
            parsed_api_url = urlsplit(api_url)
            if parsed_api_url.path.rstrip("/").endswith("/integrations/telegram/price-messages"):
                channels_api_url = urlunsplit((
                    parsed_api_url.scheme,
                    parsed_api_url.netloc,
                    "/integrations/telegram/price-channels",
                    "",
                    "",
                ))
        if channels_api_url and not api_token:
            raise RuntimeError("Set DIGISTOCKI_API_TOKEN when configuring the store channel registry API")
        return cls(
            api_id=api_id,
            api_hash=_required("TELEGRAM_API_HASH"),
            phone=os.getenv("TELEGRAM_PHONE", "").strip() or None,
            session_string=os.getenv("TELEGRAM_STRING_SESSION", "").strip() or None,
            session_path=session_path,
            database_path=db_path,
            api_url=api_url,
            api_token=api_token,
            channels_api_url=channels_api_url,
            media_orphan_retention_hours=media_orphan_retention_hours,
        )
