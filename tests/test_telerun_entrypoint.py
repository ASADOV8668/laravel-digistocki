import unittest
from pathlib import Path


class TelerunEntrypointTests(unittest.TestCase):
    def test_entrypoint_prints_build_marker_before_starting(self):
        source = (Path(__file__).resolve().parents[1] / "bot.py").read_text(encoding="utf-8")
        marker_line = 'print(f"DIGISTOCKI_BUILD={BUILD_MARKER}", flush=True)'

        self.assertIn('BUILD_MARKER = "telerun-reader-session-config-v2"', source)
        self.assertIn(marker_line, source)
        self.assertLess(source.index(marker_line), source.index("    main()"))


if __name__ == "__main__":
    unittest.main()
