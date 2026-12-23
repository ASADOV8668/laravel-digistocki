import json
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from api_client import deliver_pending
from storage import MessageStore


class FakeResponse:
    status = 200

    def __enter__(self):
        return self

    def __exit__(self, *_args):
        return False


class ApiClientTests(unittest.TestCase):
    def test_delivery_matches_laravel_batch_contract_and_marks_local_row_sent(self):
        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.add({
                "channel_id": 44,
                "channel_username": "sample",
                "message_id": 8,
                "published_at": "2026-12-24T08:30:00+00:00",
                "text": "price list",
            })
            captured = []

            def fake_urlopen(request, timeout):
                captured.append((request, timeout))
                return FakeResponse()

            with patch("api_client.urlopen", side_effect=fake_urlopen):
                self.assertEqual(deliver_pending(store, "https://example.test/inbox", "secret"), 1)

            request, timeout = captured[0]
            self.assertEqual(timeout, 20)
            self.assertEqual(request.headers["Authorization"], "Bearer secret")
            self.assertEqual(json.loads(request.data.decode()), {"messages": [{
                "channel_id": 44,
                "channel_username": "sample",
                "message_id": 8,
                "date_utc": "2026-12-24T08:30:00+00:00",
                "text": "price list",
            }]})
            self.assertEqual(store.queued_count(), 0)


if __name__ == "__main__":
    unittest.main()
