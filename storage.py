from __future__ import annotations

import sqlite3
from contextlib import contextmanager
from datetime import datetime, timezone
from pathlib import Path
from typing import Iterator


class MessageStore:
    def __init__(self, path: Path):
        self.path = path
        path.parent.mkdir(parents=True, exist_ok=True)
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
        with self.connect() as db:
            result = db.execute("""INSERT OR IGNORE INTO messages
                (channel_id, channel_username, message_id, published_at, text, created_at)
                VALUES (?, ?, ?, ?, ?, ?)""", (item["channel_id"], item["channel_username"],
                item["message_id"], item["published_at"], item["text"], now))
            db.execute("""INSERT INTO cursors VALUES (?, ?)
                ON CONFLICT(channel_id) DO UPDATE SET last_message_id=MAX(last_message_id, excluded.last_message_id)""",
                (item["channel_id"], item["message_id"]))
            return result.rowcount == 1

    def queued(self, limit: int = 100) -> list[dict]:
        with self.connect() as db:
            return [dict(row) for row in db.execute(
                "SELECT * FROM messages WHERE status='queued' ORDER BY created_at, channel_id, message_id LIMIT ?", (limit,)
            )]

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
