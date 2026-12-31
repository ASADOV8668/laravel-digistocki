import sys
import tempfile
import os
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from storage import MessageStore


class StorageTests(unittest.TestCase):
    def test_duplicate_is_ignored_and_pending_item_can_retry(self):
        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            item = {
                "channel_id": 44,
                "channel_username": "sample",
                "message_id": 8,
                "published_at": "2026-12-23T12:00:00+00:00",
                "text": "price list",
            }
            self.assertTrue(store.add(item))
            self.assertFalse(store.add(item))
            self.assertEqual(store.cursor(44), 8)
            store.failed(44, 8, "temporary network error")
            pending = store.queued()[0]
            self.assertEqual(pending["attempts"], 1)
            self.assertEqual(pending["last_error"], "temporary network error")
            store.delivered(44, 8)
            self.assertEqual(store.queued_count(), 0)

    def test_existing_database_is_migrated_with_optional_video_columns(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / "messages.sqlite3"
            store = MessageStore(path)
            with store.connect() as db:
                columns = {row[1] for row in db.execute("PRAGMA table_info(messages)")}
            self.assertTrue({"video_path", "video_original_name", "video_mime_type", "video_size_bytes", "media_items_json"}.issubset(columns))

    def test_multiple_media_metadata_is_durable_and_resolves_local_paths(self):
        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            photo = store.media_directory / "photo.jpg"
            video = store.media_directory / "clip.mp4"
            photo.write_bytes(b"photo")
            video.write_bytes(b"video")
            self.assertTrue(store.add({
                "channel_id": 44, "channel_username": "sample", "message_id": 9,
                "published_at": "2026-12-26T08:30:00+00:00", "text": "",
                "media_items": [
                    {"path": str(photo.relative_to(store.path.parent)), "name": "photo.jpg", "mime_type": "image/jpeg", "size_bytes": 5},
                    {"path": str(video.relative_to(store.path.parent)), "name": "clip.mp4", "mime_type": "video/mp4", "size_bytes": 5},
                ],
            }))
            queued = store.queued()[0]
            self.assertEqual([item["mime_type"] for item in queued["media_items"]], ["image/jpeg", "video/mp4"])
            self.assertTrue(all(Path(item["path"]).is_absolute() for item in queued["media_items"]))

    def test_cleanup_removes_delivered_media_and_old_orphans_but_preserves_queued_media(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            store = MessageStore(root / "messages.sqlite3")
            delivered = store.media_directory / "delivered.jpg"
            queued = store.media_directory / "queued.jpg"
            orphan = store.media_directory / "orphan.jpg"
            fresh_orphan = store.media_directory / "fresh.jpg"
            for path in (delivered, queued, orphan, fresh_orphan):
                path.write_bytes(b"x" * 10)

            def item(message_id, path):
                return {
                    "channel_id": 44,
                    "channel_username": "sample",
                    "message_id": message_id,
                    "published_at": "2026-12-23T12:00:00+00:00",
                    "text": "price list",
                    "media_items": [{"path": str(path.relative_to(root)), "name": path.name,
                                     "mime_type": "image/jpeg", "size_bytes": 10}],
                }

            self.assertTrue(store.add(item(8, delivered)))
            self.assertTrue(store.add(item(9, queued)))
            store.delivered(44, 8)
            old = 1_700_000_000
            os.utime(orphan, (old, old))

            removed, reclaimed = store.cleanup_media(orphan_retention_hours=24)

            self.assertEqual((removed, reclaimed), (2, 20))
            self.assertFalse(delivered.exists())
            self.assertFalse(orphan.exists())
            self.assertTrue(queued.exists())
            self.assertTrue(fresh_orphan.exists())
            self.assertEqual(store.queued_count(), 1)

    def test_cleanup_never_deletes_media_outside_managed_directory(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            store = MessageStore(root / "messages.sqlite3")
            outside = root / "keep.txt"
            outside.write_text("keep", encoding="utf-8")
            store.media_directory.mkdir(exist_ok=True)
            link = store.media_directory / "outside-link"
            try:
                link.symlink_to(outside)
            except (OSError, NotImplementedError):
                self.skipTest("symlinks are unavailable")

            self.assertEqual(store.cleanup_media(orphan_retention_hours=0), (0, 0))
            self.assertTrue(outside.exists())


if __name__ == "__main__":
    unittest.main()
