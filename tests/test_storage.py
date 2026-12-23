import sys
import tempfile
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


if __name__ == "__main__":
    unittest.main()
