import sys
import tempfile
import unittest
from datetime import datetime, timezone
from pathlib import Path
from types import SimpleNamespace

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from storage import MessageStore
from telegram_reader import poll_channels


class FakeClient:
    def __init__(self):
        self.entity = SimpleNamespace(id=9001, username="digistocki")
        self.message = SimpleNamespace(
            id=77,
            date=datetime(2026, 12, 24, 10, 0, tzinfo=timezone.utc),
            message="controlled test post",
        )
        self.iter_calls = []

    async def get_entity(self, _channel):
        return self.entity

    async def get_messages(self, _entity, limit):
        return [self.message] if limit == 1 else []

    async def iter_messages(self, _entity, **kwargs):
        self.iter_calls.append(kwargs)
        if kwargs.get("limit") == 1:
            yield self.message


class TelegramReaderTests(unittest.IsolatedAsyncioTestCase):
    async def test_default_first_poll_skips_old_posts(self):
        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            client = FakeClient()

            count = await poll_channels(client, ("digistocki",), store)

            self.assertEqual(count, 0)
            self.assertEqual(store.queued_count(), 0)
            self.assertEqual(store.cursor(9001), 77)
            self.assertEqual(client.iter_calls, [])

    async def test_opt_in_backfill_reads_only_one_message_from_named_channel(self):
        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            client = FakeClient()

            count = await poll_channels(
                client,
                ("digistocki",),
                store,
                backfill_channel="digistocki",
                backfill_limit=1,
            )

            self.assertEqual(count, 1)
            self.assertEqual(store.queued_count(), 1)
            self.assertEqual(store.cursor(9001), 77)
            self.assertEqual(client.iter_calls, [{"limit": 1, "reverse": True}])

    async def test_unavailable_channel_does_not_block_later_channels(self):
        class PartiallyUnavailableClient(FakeClient):
            async def get_entity(self, channel):
                if channel == "unavailable":
                    raise ValueError("channel cannot be resolved")
                return self.entity

        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            client = PartiallyUnavailableClient()

            count = await poll_channels(client, ("unavailable", "digistocki"), store)

            self.assertEqual(count, 0)
            self.assertEqual(store.cursor(9001), 77)


if __name__ == "__main__":
    unittest.main()
