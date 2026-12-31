import json
import io
import sys
import tempfile
import unittest
from contextlib import redirect_stdout
from urllib.error import HTTPError
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from api_client import deliver_pending, fetch_authorized_channels, resolve_channels
from storage import MessageStore


class FakeResponse:
    status = 200

    def __init__(self, body=b'{"accepted":1}', headers=None):
        self.body = body
        self.headers = headers or {"Content-Type": "application/json"}

    def __enter__(self):
        return self

    def __exit__(self, *_args):
        return False

    def read(self, size=-1):
        return self.body if size < 0 else self.body[:size]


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
            self.assertEqual(request.headers["Accept"], "application/json")
            self.assertEqual(json.loads(request.data.decode()), {"messages": [{
                "channel_id": 44,
                "channel_username": "sample",
                "message_id": 8,
                "date_utc": "2026-12-24T08:30:00+00:00",
                "text": "price list",
            }]})
            self.assertEqual(store.queued_count(), 0)

    def test_fetches_authorized_channels_with_bearer_token(self):
        captured = []

        def fake_urlopen(request, timeout):
            captured.append((request, timeout))
            return FakeResponse(b'{"channels":[{"store_id":10,"channel_username":"@Bamatelll"},{"store_id":12,"channel_username":"moboday_ir"}]}')

        with patch("api_client.urlopen", side_effect=fake_urlopen):
            channels = fetch_authorized_channels("https://example.test/price-channels", "secret")

        request, timeout = captured[0]
        self.assertEqual(channels, ("bamatelll", "moboday_ir"))
        self.assertEqual(request.method, "GET")
        self.assertEqual(request.headers["Authorization"], "Bearer secret")
        self.assertEqual(timeout, 20)

    def test_video_delivery_uses_media_array_multipart_and_marks_row_sent(self):
        with tempfile.TemporaryDirectory() as folder:
            video = Path(folder) / "clip.mp4"
            video.write_bytes(b"test video bytes")
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.add({"channel_id": 44, "channel_username": "sample", "message_id": 9,
                       "published_at": "2026-12-26T08:30:00+00:00", "text": "",
                       "video_path": str(video), "video_mime_type": "video/mp4", "video_original_name": "clip.mp4",
                       "video_size_bytes": video.stat().st_size})
            captured = []

            def fake_urlopen(request, timeout):
                captured.append(request)
                return FakeResponse()

            with patch("api_client.urlopen", side_effect=fake_urlopen):
                self.assertEqual(deliver_pending(store, "https://example.test/inbox", "secret"), 1)

            request = captured[0]
            self.assertIn("multipart/form-data; boundary=", request.headers["Content-type"])
            self.assertIn(b'name="messages"', request.data)
            self.assertIn(b'name="media[]"', request.data)
            self.assertIn(b"test video bytes", request.data)
            metadata = request.data.split(b"\r\n\r\n", 1)[1].split(b"\r\n--", 1)[0]
            self.assertEqual(json.loads(metadata.decode("utf-8")), [{
                "channel_id": 44,
                "channel_username": "sample",
                "message_id": 9,
                "date_utc": "2026-12-26T08:30:00+00:00",
                "text": "",
            }])
            self.assertEqual(store.queued_count(), 0)

    def test_media_delivery_logs_site_response_counts_without_raw_payload(self):
        with tempfile.TemporaryDirectory() as folder:
            photo = Path(folder) / "phone.jpg"
            photo.write_bytes(b"photo bytes")
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.add({"channel_id": 44, "channel_username": "sample", "message_id": 11,
                       "published_at": "2026-12-26T08:30:00+00:00", "text": "private listing text",
                       "media_items": [{"path": str(photo), "name": "phone.jpg", "mime_type": "image/jpeg",
                                        "size_bytes": photo.stat().st_size}]})
            response = FakeResponse(json.dumps({
                "accepted": 1, "created": 1, "media_received": 1, "media_stored": 1,
                "media_backfilled": 0, "private": "must not be logged",
            }).encode())
            output = io.StringIO()
            with patch("api_client.urlopen", return_value=response):
                with redirect_stdout(output):
                    self.assertEqual(deliver_pending(store, "https://example.test/inbox", "secret"), 1)

            logged = output.getvalue()
            self.assertIn("Delivery response for sample:11: HTTP 200", logged)
            self.assertIn("accepted=1, created=1, media_received=1, media_stored=1, media_backfilled=0", logged)
            self.assertIn("sent_media=1", logged)
            self.assertNotIn("private listing text", logged)
            self.assertNotIn("must not be logged", logged)
            self.assertNotIn("secret", logged)
            self.assertEqual(store.queued_count(), 0)

    def test_successful_http_without_json_response_logs_unavailable_fields(self):
        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.add({"channel_id": 44, "channel_username": "sample", "message_id": 13,
                       "published_at": "2026-12-24T08:30:00+00:00", "text": "price list"})
            output = io.StringIO()
            response = FakeResponse(b"not-json", {"Content-Type": "text/html"})
            response.geturl = lambda: "https://example.test/login"
            with patch("api_client.urlopen", return_value=response):
                with redirect_stdout(output):
                    self.assertEqual(deliver_pending(store, "https://user:password@example.test/inbox?token=hidden", "secret", attempts=1), 0)

            self.assertIn("API success was not confirmed (HTTP 200; content_type=text/html; body_bytes=8; route_ack=missing; response_fields=unavailable; redirect=yes; response_endpoint=https://example.test/login)", output.getvalue())
            self.assertNotIn("password", output.getvalue())
            self.assertNotIn("hidden", output.getvalue())
            self.assertNotIn("secret", output.getvalue())
            self.assertEqual(store.queued_count(), 1)

    def test_empty_json_body_with_site_ingest_ack_is_confirmed_and_delivered(self):
        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.add({"channel_id": 44, "channel_username": "sample", "message_id": 14,
                       "published_at": "2026-12-24T08:30:00+00:00", "text": "price list"})
            response = FakeResponse(b"", {
                "Content-Type": "application/json",
                "X-DigiStocki-Ingest-Ack": "v1; accepted=1",
            })

            with patch("api_client.urlopen", return_value=response):
                self.assertEqual(deliver_pending(
                    store, "https://user:password@example.test/inbox?token=hidden", "secret"), 1)

            self.assertEqual(store.queued_count(), 0)

    def test_multiple_photo_and_video_files_use_repeated_media_parts(self):
        with tempfile.TemporaryDirectory() as folder:
            photo = Path(folder) / "phone.jpg"
            video = Path(folder) / "offer.mp4"
            photo.write_bytes(b"photo bytes")
            video.write_bytes(b"video bytes")
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.add({"channel_id": 44, "channel_username": "sample", "message_id": 10,
                       "published_at": "2026-12-26T08:30:00+00:00", "text": "offer",
                       "media_items": [
                           {"path": str(photo), "name": "phone.jpg", "mime_type": "image/jpeg", "size_bytes": photo.stat().st_size},
                           {"path": str(video), "name": "offer.mp4", "mime_type": "video/mp4", "size_bytes": video.stat().st_size},
                       ]})
            captured = []

            def fake_urlopen(request, timeout):
                captured.append(request)
                return FakeResponse()

            with patch("api_client.urlopen", side_effect=fake_urlopen):
                self.assertEqual(deliver_pending(store, "https://example.test/inbox", "secret"), 1)

            body = captured[0].data
            self.assertEqual(body.count(b'name="media[]"'), 2)
            self.assertIn(b"image/jpeg", body)
            self.assertIn(b"video/mp4", body)
            self.assertIn(b"photo bytes", body)
            self.assertIn(b"video bytes", body)

    def test_invalid_registry_response_is_rejected(self):
        with patch("api_client.urlopen", return_value=FakeResponse(b'{"channels":[{"channel_username":"bad"}]}')):
            with self.assertRaises(RuntimeError):
                fetch_authorized_channels("https://example.test/price-channels", "secret")

    def test_dynamic_registry_returns_only_store_authorized_channels(self):
        captured = []

        def fake_urlopen(request, timeout):
            captured.append(request.full_url)
            return FakeResponse(b'{"channels":[{"store_id":10,"channel_username":"bamatelll"}]}')

        with patch("api_client.urlopen", side_effect=fake_urlopen):
            channels = resolve_channels("https://example.test/price-channels", "secret")

        self.assertEqual(channels, ("bamatelll",))
        self.assertEqual(captured, ["https://example.test/price-channels"])

    def test_registry_failure_fails_closed_instead_of_polling_old_channels(self):
        with patch("api_client.urlopen", side_effect=TimeoutError):
            channels = resolve_channels("https://example.test/price-channels", "secret")

        self.assertEqual(channels, ())

    def test_registry_http_error_logs_status_without_response_body(self):
        error = HTTPError("https://example.test/price-channels", 401, "Unauthorized", {}, None)
        with patch("api_client.urlopen", side_effect=error):
            output = io.StringIO()
            with redirect_stdout(output):
                channels = resolve_channels("https://example.test/price-channels", "secret")

        self.assertEqual(channels, ())
        self.assertIn("HTTP 401", output.getvalue())
        self.assertNotIn("secret", output.getvalue())

    def test_delivery_logs_laravel_validation_fields_for_422_and_keeps_message_queued(self):
        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.add({"channel_id": 44, "channel_username": "sample", "message_id": 12,
                       "published_at": "2026-12-24T08:30:00+00:00", "text": "price list"})
            body = json.dumps({"message": "The given data was invalid.", "errors": {
                "messages.0.date_utc": ["The messages.0.date utc field is required."],
            }}).encode()
            error = HTTPError("https://example.test/inbox", 422, "Unprocessable Entity", {}, io.BytesIO(body))

            with patch("api_client.urlopen", side_effect=error):
                output = io.StringIO()
                with redirect_stdout(output):
                    self.assertEqual(deliver_pending(store, "https://example.test/inbox", "secret", attempts=1), 0)

            self.assertIn("messages.0.date_utc", output.getvalue())
            self.assertIn("field is required", output.getvalue())
            self.assertEqual(store.queued_count(), 1)
            self.assertNotIn("secret", output.getvalue())

    def test_missing_registry_does_not_fall_back_to_test_channels(self):
        self.assertEqual(resolve_channels(None, None), ())

    def test_delivery_skips_queued_messages_from_unlisted_channels_without_dropping_them(self):
        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.add({
                "channel_id": 44,
                "channel_username": "revokedchannel",
                "message_id": 8,
                "published_at": "2026-12-24T08:30:00+00:00",
                "text": "price list",
            })

            with patch("api_client.urlopen") as urlopen:
                self.assertEqual(deliver_pending(store, "https://example.test/inbox", "secret", allowed_channels=("otherchannel",)), 0)

            urlopen.assert_not_called()
            self.assertEqual(store.queued_count(), 1)

    def test_authorized_delivery_batch_is_not_blocked_by_old_unauthorized_messages(self):
        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            for message_id in range(1, 106):
                store.add({"channel_id": 44, "channel_username": "revoked", "message_id": message_id,
                           "published_at": f"2026-12-24T08:{message_id % 60:02d}:00+00:00", "text": "old"})
            store.add({"channel_id": 45, "channel_username": "@approved", "message_id": 500,
                       "published_at": "2026-12-24T09:00:00+00:00", "text": "new authorized message"})

            total, authorized, unauthorized = store.queued_counts(("approved",))
            batch = store.queued(allowed_channels=("approved",))

            self.assertEqual((total, authorized, unauthorized), (106, 1, 105))
            self.assertEqual([(item["channel_username"], item["message_id"]) for item in batch], [("@approved", 500)])
            with patch("api_client.urlopen", return_value=FakeResponse()):
                self.assertEqual(deliver_pending(store, "https://example.test/inbox", "secret",
                                                 allowed_channels=("approved",)), 1)
            self.assertEqual(store.queued_count(), 105)

    def test_media_message_does_not_replace_channel_allowlist_for_later_items(self):
        with tempfile.TemporaryDirectory() as folder:
            photo = Path(folder) / "phone.jpg"
            photo.write_bytes(b"photo bytes")
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.add({"channel_id": 44, "channel_username": "approved", "message_id": 1,
                       "published_at": "2026-12-24T08:30:00+00:00", "text": "photo",
                       "media_items": [{"path": str(photo), "name": "phone.jpg", "mime_type": "image/jpeg"}]})
            store.add({"channel_id": 44, "channel_username": "approved", "message_id": 2,
                       "published_at": "2026-12-24T08:31:00+00:00", "text": "text only"})
            store.add({"channel_id": 45, "channel_username": "revoked", "message_id": 3,
                       "published_at": "2026-12-24T08:32:00+00:00", "text": "must not send"})
            output = io.StringIO()

            with patch("api_client.urlopen", return_value=FakeResponse()) as urlopen:
                with redirect_stdout(output):
                    self.assertEqual(deliver_pending(store, "https://example.test/inbox", "secret",
                                                     allowed_channels=("approved",)), 2)

            self.assertEqual(urlopen.call_count, 2)
            self.assertEqual(store.queued_count(), 1)
            self.assertIn("unauthorized_pending=1", output.getvalue())
            self.assertIn("Delivery response for approved:1", output.getvalue())
            self.assertIn("Delivery response for approved:2", output.getvalue())

    def test_invalid_media_is_logged_and_does_not_hide_later_authorized_items(self):
        with tempfile.TemporaryDirectory() as folder:
            store = MessageStore(Path(folder) / "messages.sqlite3")
            store.add({"channel_id": 44, "channel_username": "approved", "message_id": 1,
                       "published_at": "2026-12-24T08:30:00+00:00", "text": "photo",
                       "media_items": [{"path": str(Path(folder) / "missing.jpg"),
                                        "name": "missing.jpg", "mime_type": "image/jpeg"}]})
            store.add({"channel_id": 44, "channel_username": "approved", "message_id": 2,
                       "published_at": "2026-12-24T08:31:00+00:00", "text": "text only"})
            output = io.StringIO()

            with patch("api_client.urlopen", return_value=FakeResponse()) as urlopen:
                with redirect_stdout(output):
                    self.assertEqual(deliver_pending(store, "https://example.test/inbox", "secret",
                                                     allowed_channels=("approved",)), 1)

            self.assertEqual(urlopen.call_count, 1)
            self.assertIn("media_file_missing", output.getvalue())
            self.assertIn("Delivery response for approved:2", output.getvalue())
            self.assertEqual(store.queued_count(), 1)


if __name__ == "__main__":
    unittest.main()
