from __future__ import annotations

import json
import sqlite3
from contextlib import contextmanager
from datetime import datetime, timezone
from pathlib import Path
from typing import Iterator


class MessageStore:
    def __init__(self, path: Path):
        self.path = path
        path.parent.mkdir(parents=True, exist_ok=True)
        self.media_directory = path.parent / "telegram-media"
        self.media_directory.mkdir(parents=True, exist_ok=True)
        # Keep the older attribute for callers and queues created by the video-only version.
        self.video_directory = self.media_directory
        with self.connect() as db:
            db.execute("PRAGMA journal_mode=WAL")
            db.execute("PRAGMA synchronous=FULL")
            db.executescript("""
                CREATE TABLE IF NOT EXISTS messages (
                    channel_id INTEGER NOT NULL,
                    channel_username TEXT NOT NULL,
                    message_id INTEGER NOT NULL,
                    published_at TEXT NOT NULL,
                    text TEXT NOT NULL,
                    status TEXT NOT NULL DEFAULT 'queued',
                    attempts INTEGER NOT NULL DEFAULT 0,
                    last_error TEXT,
                    created_at TEXT NOT NULL,
                    PRIMARY KEY (channel_id, message_id)
                );
                CREATE TABLE IF NOT EXISTS cursors (
                    channel_id INTEGER PRIMARY KEY,
                    last_message_id INTEGER NOT NULL
                );
            """)
            existing = {row[1] for row in db.execute("PRAGMA table_info(messages)")}
            for name, sql_type in (("video_path", "TEXT"), ("video_original_name", "TEXT"),
                                   ("video_mime_type", "TEXT"), ("video_size_bytes", "INTEGER"),
                                   ("media_items_json", "TEXT")):
                if name not in existing:
                    db.execute(f"ALTER TABLE messages ADD COLUMN {name} {sql_type}")

    @contextmanager
    def connect(self) -> Iterator[sqlite3.Connection]:
        db = sqlite3.connect(self.path, timeout=30)
        db.row_factory = sqlite3.Row
        try:
            yield db
            db.commit()
        except Exception:
            db.rollback()
            raise
        finally:
            db.close()

    def cursor(self, channel_id: int) -> int | None:
        with self.connect() as db:
            row = db.execute("SELECT last_message_id FROM cursors WHERE channel_id=?", (channel_id,)).fetchone()
            return int(row[0]) if row else None

    def initialize_cursor(self, channel_id: int, latest_id: int) -> None:
        with self.connect() as db:
            db.execute("INSERT OR IGNORE INTO cursors VALUES (?, ?)", (channel_id, latest_id))

    def add(self, item: dict) -> bool:
        now = datetime.now(timezone.utc).isoformat(timespec="seconds")
        media_items = list(item.get("media_items") or [])
        if not media_items and item.get("video_path"):
            media_items = [{
                "path": item["video_path"],
                "name": item.get("video_original_name") or Path(item["video_path"]).name,
                "mime_type": item.get("video_mime_type") or "video/mp4",
                "size_bytes": int(item.get("video_size_bytes") or 0),
            }]
        with self.connect() as db:
            result = db.execute("""INSERT OR IGNORE INTO messages
                (channel_id, channel_username, message_id, published_at, text, video_path,
                 video_original_name, video_mime_type, video_size_bytes, media_items_json, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)""", (item["channel_id"], item["channel_username"],
                item["message_id"], item["published_at"], item["text"], item.get("video_path"),
                item.get("video_original_name"), item.get("video_mime_type"), item.get("video_size_bytes"),
                json.dumps(media_items, ensure_ascii=False) if media_items else None, now))
            cursor_message_id = int(item.get("cursor_message_id", item["message_id"]))
            db.execute("""INSERT INTO cursors VALUES (?, ?)
                ON CONFLICT(channel_id) DO UPDATE SET last_message_id=MAX(last_message_id, excluded.last_message_id)""",
                (item["channel_id"], cursor_message_id))
            inserted = result.rowcount == 1
        if not inserted:
            paths = [entry.get("path") for entry in media_items]
            if item.get("video_path"):
                paths.append(item["video_path"])
            for value in set(path for path in paths if isinstance(path, str) and path):
                media_path = Path(value)
                if not media_path.is_absolute():
                    media_path = self.path.parent / media_path
                media_path.unlink(missing_ok=True)
        return inserted

    def queued(self, limit: int = 100) -> list[dict]:
        with self.connect() as db:
            rows = [dict(row) for row in db.execute(
                "SELECT * FROM messages WHERE status='queued' ORDER BY created_at, channel_id, message_id LIMIT ?", (limit,)
            )]
        for row in rows:
            raw_items = row.get("media_items_json")
            try:
                media_items = json.loads(raw_items) if raw_items else []
            except (TypeError, json.JSONDecodeError):
                media_items = []
            if not media_items and row.get("video_path"):
                media_items = [{
                    "path": row["video_path"],
                    "name": row.get("video_original_name") or Path(row["video_path"]).name,
                    "mime_type": row.get("video_mime_type") or "video/mp4",
                    "size_bytes": int(row.get("video_size_bytes") or 0),
                }]
            resolved_items = []
            for item in media_items:
                if not isinstance(item, dict) or not item.get("path"):
                    continue
                media_path = Path(item["path"])
                if not media_path.is_absolute():
                    media_path = self.path.parent / media_path
                resolved_items.append({**item, "path": str(media_path.resolve())})
            row["media_items"] = resolved_items
            row.pop("media_items_json", None)
            if row.get("video_path"):
                row["video_path"] = str((self.path.parent / row["video_path"]).resolve())
        return rows

    def delivered(self, channel_id: int, message_id: int) -> None:
        with self.connect() as db:
            db.execute("UPDATE messages SET status='sent', last_error=NULL WHERE channel_id=? AND message_id=?", (channel_id, message_id))

    def failed(self, channel_id: int, message_id: int, error: str) -> None:
        with self.connect() as db:
            db.execute("UPDATE messages SET attempts=attempts+1, last_error=? WHERE channel_id=? AND message_id=?",
                       (error[:1000], channel_id, message_id))

    def queued_count(self) -> int:
        with self.connect() as db:
            return int(db.execute("SELECT COUNT(*) FROM messages WHERE status='queued'").fetchone()[0])
