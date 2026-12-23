import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from bot import DEFAULT_INTERVAL_SECONDS, run_worker


class StopAfterFirstSleep(Exception):
    pass


class TelerunWorkerTests(unittest.IsolatedAsyncioTestCase):
    async def test_polls_immediately_then_waits_thirty_minutes(self):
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


if __name__ == "__main__":
    unittest.main()
