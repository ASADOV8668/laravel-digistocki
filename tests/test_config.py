import os
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from config import Config


class ConfigTests(unittest.TestCase):
    def test_reads_renamed_telegram_string_session_variable(self):
        with tempfile.TemporaryDirectory() as folder:
            environment = {
                "TELEGRAM_API_ID": "12345",
                "TELEGRAM_API_HASH": "test-hash",
                "TELEGRAM_STRING_SESSION": "test-session-string",
                "DATA_DIR": folder,
            }
            with patch.dict(os.environ, environment, clear=True):
                config = Config.from_env()

        self.assertEqual(config.session_string, "test-session-string")

    def test_derives_channel_registry_endpoint_from_ingest_endpoint(self):
        with tempfile.TemporaryDirectory() as folder:
            environment = {
                "TELEGRAM_API_ID": "12345",
                "TELEGRAM_API_HASH": "test-hash",
                "DATA_DIR": folder,
                "DIGISTOCKI_API_URL": "https://example.test/integrations/telegram/price-messages",
                "DIGISTOCKI_API_TOKEN": "test-token",
            }
            with patch.dict(os.environ, environment, clear=True):
                config = Config.from_env()

        self.assertEqual(config.channels_api_url, "https://example.test/integrations/telegram/price-channels")

    def test_old_static_channel_environment_is_not_used(self):
        with tempfile.TemporaryDirectory() as folder:
            environment = {
                "TELEGRAM_API_ID": "12345",
                "TELEGRAM_API_HASH": "test-hash",
                "DATA_DIR": folder,
                "TELEGRAM_CHANNELS": "oldtestchannel",
                "TELEGRAM_BACKFILL_CHANNEL": "oldtestchannel",
                "TELEGRAM_BACKFILL_LIMIT": "5",
            }
            with patch.dict(os.environ, environment, clear=True):
                config = Config.from_env()

        self.assertIsNone(config.channels_api_url)
        self.assertIsNone(config.api_url)

    def test_media_cleanup_retention_can_be_configured(self):
        with tempfile.TemporaryDirectory() as folder:
            environment = {
                "TELEGRAM_API_ID": "12345",
                "TELEGRAM_API_HASH": "test-hash",
                "DATA_DIR": folder,
                "MEDIA_ORPHAN_RETENTION_HOURS": "36",
            }
            with patch.dict(os.environ, environment, clear=True):
                config = Config.from_env()

        self.assertEqual(config.media_orphan_retention_hours, 36)

    def test_media_cleanup_retention_rejects_negative_values(self):
        with tempfile.TemporaryDirectory() as folder:
            environment = {
                "TELEGRAM_API_ID": "12345",
                "TELEGRAM_API_HASH": "test-hash",
                "DATA_DIR": folder,
                "MEDIA_ORPHAN_RETENTION_HOURS": "-1",
            }
            with patch.dict(os.environ, environment, clear=True):
                with self.assertRaisesRegex(RuntimeError, "non-negative integer"):
                    Config.from_env()


if __name__ == "__main__":
    unittest.main()
