from __future__ import annotations


_KNOWN_FAILURES = {
    ("configuration", "Required environment variable is missing: TELEGRAM_API_ID"): "missing_telegram_api_id",
    ("configuration", "TELEGRAM_API_ID must be an integer"): "invalid_telegram_api_id",
    ("configuration", "Required environment variable is missing: TELEGRAM_API_HASH"): "missing_telegram_api_hash",
    (
        "configuration",
        "Set both DIGISTOCKI_API_URL and DIGISTOCKI_API_TOKEN, or leave both empty",
    ): "api_url_token_pair_mismatch",
    (
        "configuration",
        "Set DIGISTOCKI_API_TOKEN when configuring the store channel registry API",
    ): "channel_registry_token_missing",
    (
        "telegram_authorization",
        "Telegram session is not authorized and this run has no interactive input. "
        "Authorize locally and set TELEGRAM_STRING_SESSION as a Telerun secret.",
    ): "session_unauthorized_noninteractive",
    (
        "telegram_authorization",
        "Set TELEGRAM_PHONE for the one-time interactive authorization step.",
    ): "phone_missing_for_interactive_authorization",
}


def safe_failure_reason(stage: str, exc: Exception) -> str:
    """Return a fixed diagnostic label without echoing arbitrary exception text."""
    return _KNOWN_FAILURES.get((stage, str(exc)), f"unexpected_{type(exc).__name__}")
