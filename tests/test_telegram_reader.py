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

    async def test_new_video_message_is_downloaded_and_queued_with_text_metadata(self):
        class VideoClient(FakeClient):
            def __init__(self, folder):
                super().__init__()
                self.message.message = ""
                self.message.video = object()
                self.message.file = SimpleNamespace(size=4, mime_type="video/mp4", name="offer.mp4")
                self.folder = folder

            async def download_media(self, _message, file):
                Path(file).write_bytes(b"video")
                return file

            async def iter_messages(self, _entity, **kwargs):
                self.iter_calls.append(kwargs)
                if kwargs.get("min_id") == 76:
                    yield self.message

        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.initialize_cursor(9001, 76)
            client = VideoClient(folder)
            count = await poll_channels(client, ("digistocki",), store)
            item = store.queued()[0]

            self.assertEqual(count, 1)
            self.assertEqual(item["video_mime_type"], "video/mp4")
            self.assertEqual(item["video_size_bytes"], 5)
            self.assertEqual(Path(item["video_path"]).read_bytes(), b"video")
            self.assertEqual(item["media_items"][0]["mime_type"], "video/mp4")

    async def test_new_photo_message_is_downloaded_and_queued(self):
        class PhotoClient(FakeClient):
            def __init__(self):
                super().__init__()
                self.message.message = "phone photo"
                self.message.photo = object()
                self.message.file = SimpleNamespace(size=4, mime_type="image/jpeg", name="phone.jpg")

            async def download_media(self, _message, file):
                Path(file).write_bytes(b"photo")
                return file

            async def iter_messages(self, _entity, **kwargs):
                self.iter_calls.append(kwargs)
                if kwargs.get("min_id") == 76:
                    yield self.message

        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.initialize_cursor(9001, 76)
            count = await poll_channels(PhotoClient(), ("digistocki",), store)
            item = store.queued()[0]
            self.assertEqual(count, 1)
            self.assertEqual(item["media_items"][0]["mime_type"], "image/jpeg")
            self.assertEqual(Path(item["media_items"][0]["path"]).read_bytes(), b"photo")

    async def test_photo_and_video_album_is_queued_as_one_message_with_all_media(self):
        class MixedAlbumClient(FakeClient):
            def __init__(self):
                super().__init__()
                self.messages = [
                    SimpleNamespace(
                        id=77, date=datetime(2026, 12, 24, 10, 0, tzinfo=timezone.utc),
                        message="price list", grouped_id=5001, photo=object(),
                        file=SimpleNamespace(size=4, mime_type="image/jpeg", name="phone.jpg"),
                    ),
                    SimpleNamespace(
                        id=78, date=datetime(2026, 12, 24, 10, 0, tzinfo=timezone.utc),
                        message="", grouped_id=5001, video=object(),
                        file=SimpleNamespace(size=5, mime_type="video/mp4", name="offer.mp4"),
                    ),
                ]

            async def get_messages(self, _entity, limit):
                return [self.messages[-1]] if limit == 1 else []

            async def iter_messages(self, _entity, **kwargs):
                self.iter_calls.append(kwargs)
                if kwargs.get("min_id") == 76:
                    for message in self.messages:
                        yield message

            async def download_media(self, message, file):
                payload = b"video" if getattr(message, "video", None) else b"photo"
                Path(file).write_bytes(payload)
                return file

        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.initialize_cursor(9001, 76)
            client = MixedAlbumClient()

            count = await poll_channels(client, ("digistocki",), store)
            item = store.queued()[0]

            self.assertEqual(count, 1)
            self.assertEqual(store.queued_count(), 1)
            self.assertEqual(store.cursor(9001), 78)
            self.assertEqual(item["message_id"], 77)
            self.assertEqual(item["text"], "price list")
            self.assertEqual([media["mime_type"] for media in item["media_items"]], ["image/jpeg", "video/mp4"])
            self.assertEqual([Path(media["path"]).read_bytes() for media in item["media_items"]], [b"photo", b"video"])

            self.assertEqual(await poll_channels(client, ("digistocki",), store), 0)
            self.assertEqual(store.queued_count(), 1)

    async def test_duplicate_photo_poll_does_not_remove_media_already_queued(self):
        class PhotoClient(FakeClient):
            def __init__(self):
                super().__init__()
                self.message.message = "phone photo"
                self.message.photo = object()
                self.message.file = SimpleNamespace(size=4, mime_type="image/jpeg", name="phone.jpg")

            async def download_media(self, _message, file):
                Path(file).write_bytes(b"new photo bytes")
                return file

            async def iter_messages(self, _entity, **kwargs):
                if kwargs.get("min_id") == 76:
                    yield self.message

        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.initialize_cursor(9001, 76)
            existing = store.media_directory / "already-queued.jpg"
            existing.write_bytes(b"original photo bytes")
            store.add({"channel_id": 9001, "channel_username": "digistocki", "message_id": 77,
                       "published_at": "2026-12-24T10:00:00+00:00", "text": "phone photo",
                       "media_items": [{"path": str(existing.relative_to(store.path.parent)), "name": "already-queued.jpg",
                                        "mime_type": "image/jpeg", "size_bytes": existing.stat().st_size}]})

            await poll_channels(PhotoClient(), ("digistocki",), store)

            self.assertEqual(existing.read_bytes(), b"original photo bytes")
            self.assertEqual(store.queued_count(), 1)


if __name__ == "__main__":
    unittest.main()
