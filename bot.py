"""Telerun-friendly entry point. The platform can start this file directly."""

from main import main

BUILD_MARKER = "telerun-reader-session-config-v2"


if __name__ == "__main__":
    print(f"DIGISTOCKI_BUILD={BUILD_MARKER}", flush=True)
    main()
