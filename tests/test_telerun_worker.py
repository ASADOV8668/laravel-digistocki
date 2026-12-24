import sys
import unittest
from contextlib import redirect_stdout
from io import StringIO
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from bot import DEFAULT_INTERVAL_SECONDS, run_worker


class StopAfterFirstSleep(Exception):
    pass


class SafeStageFailure(Exception):
    stage = "configuration"
    reason = "missing_telegram_api_hash"


class TelerunWorkerTests(unittest.IsolatedAsyncioTestCase):
    async def test_polls_immediately_then_waits_five_minutes(self):
        calls = []

        async def poll():
            calls.append("poll")

        async def sleep(seconds):
            calls.append(seconds)
            raise StopAfterFirstSleep

        with self.assertRaises(StopAfterFirstSleep):
            await run_worker(poll=poll, sleep=sleep)

        self.assertEqual(calls, ["poll", DEFAULT_INTERVAL_SECONDS])

    async def test_poll_error_does_not_end_worker(self):
        calls = []

        async def poll():
            calls.append("poll")
            raise RuntimeError("sample failure")

        async def sleep(seconds):
            calls.append(seconds)
            raise StopAfterFirstSleep

        with self.assertRaises(StopAfterFirstSleep):
            await run_worker(poll=poll, sleep=sleep)

        self.assertEqual(calls, ["poll", DEFAULT_INTERVAL_SECONDS])

    async def test_poll_stage_failure_logs_safe_stage_and_reason(self):
        calls = []

        async def poll():
            calls.append("poll")
            raise SafeStageFailure("never include this message in logs")

        async def sleep(seconds):
            calls.append(seconds)
            raise StopAfterFirstSleep

        output = StringIO()
        with redirect_stdout(output):
            with self.assertRaises(StopAfterFirstSleep):
                await run_worker(poll=poll, sleep=sleep)

        self.assertIn("stage=configuration, reason=missing_telegram_api_hash", output.getvalue())
        self.assertEqual(calls, ["poll", DEFAULT_INTERVAL_SECONDS])

    async def test_unclassified_error_does_not_log_exception_message(self):
        async def poll():
            raise RuntimeError("secret-token-must-not-appear")

        async def sleep(_seconds):
            raise StopAfterFirstSleep

        output = StringIO()
        with redirect_stdout(output):
            with self.assertRaises(StopAfterFirstSleep):
                await run_worker(poll=poll, sleep=sleep)

        self.assertIn("stage=unclassified, error_type=RuntimeError", output.getvalue())
        self.assertNotIn("secret-token-must-not-appear", output.getvalue())


if __name__ == "__main__":
    unittest.main()
