"""Telerun worker that polls admin-authorized DigiStocki store channels."""

from __future__ import annotations

import asyncio
import os
from collections.abc import Awaitable, Callable

BUILD_MARKER = "telerun-reader-managed-store-channels-v12-response-routing-diagnostics"
DEFAULT_INTERVAL_SECONDS = 5 * 60


async def run_worker(
    interval_seconds: int = DEFAULT_INTERVAL_SECONDS,
    poll: Callable[[], Awaitable[None]] | None = None,
    sleep: Callable[[float], Awaitable[None]] = asyncio.sleep,
) -> None:
    if interval_seconds < 1:
        raise ValueError("POLL_INTERVAL_SECONDS must be a positive integer")

    print(
        f"DIGISTOCKI_BUILD={BUILD_MARKER}; polling every {interval_seconds} seconds",
        flush=True,
    )
    if poll is None:
        from main import run as poll

    while True:
        try:
            await poll()
        except Exception as exc:
            # Keep the worker alive for the next scheduled attempt without
            # leaking credentials that may appear in exception details.
            if getattr(exc, "stage", None) and getattr(exc, "reason", None):
                # PollStageFailure values are fixed labels produced by main.py.
                print(
                    f"Poll cycle failed (stage={exc.stage}, reason={exc.reason}); "
                    "retrying after interval.",
                    flush=True,
                )
            else:
                print(
                    f"Poll cycle failed (stage=unclassified, error_type={type(exc).__name__}); "
                    "retrying after interval.",
                    flush=True,
                )
        await sleep(interval_seconds)


def main() -> None:
    interval_seconds = int(os.getenv("POLL_INTERVAL_SECONDS", str(DEFAULT_INTERVAL_SECONDS)))
    asyncio.run(run_worker(interval_seconds=interval_seconds))


if __name__ == "__main__":
    main()
