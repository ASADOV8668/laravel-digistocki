import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from diagnostics import safe_failure_reason


class PollDiagnosticsTests(unittest.TestCase):
    def test_known_configuration_errors_have_actionable_safe_labels(self):
        self.assertEqual(
            safe_failure_reason(
                "configuration",
                RuntimeError("Set both DIGISTOCKI_API_URL and DIGISTOCKI_API_TOKEN, or leave both empty"),
            ),
            "api_url_token_pair_mismatch",
        )

    def test_unrecognized_error_message_is_never_returned(self):
        secret = "private-value-must-not-be-logged"
        reason = safe_failure_reason("configuration", RuntimeError(secret))
        self.assertEqual(reason, "unexpected_RuntimeError")
        self.assertNotIn(secret, reason)


if __name__ == "__main__":
    unittest.main()
