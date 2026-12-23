# DigiStocki Telegram price reader

Python 3.11 + Telethon, designed as a one-shot polling job for a scheduler.
It reads new posts from comma-separated public channels, stores them durably
in SQLite with per-channel cursors, and exits. On first encounter with a
channel it records the latest message ID and deliberately skips old posts.

## Configure

Copy `.env.example` to `.env` for local use, fill Telegram API ID/hash and the
authorized account phone number, and set `TELEGRAM_CHANNELS` to a comma-
separated list. Add secrets through the host's secret/environment settings in
Telerun. Keep `TELEGRAM_SESSION_PATH` and `DATABASE_PATH` on persistent storage.

Install and run:

```sh
python3.11 -m venv .venv
. .venv/bin/activate
pip install -r requirements.txt
python main.py --authorize
python bot.py
```

`--authorize` is an interactive one-time step. A cron invocation must use an
already-authorized session and a persistent session path. Verify Telerun's
secure session provisioning and persistent-volume behavior before scheduling.
Schedule `python main.py` every two hours only after that verification.
On platforms that start a selected Python file from a Run button, select
`bot.py` as the entry point.

The queue has a unique `(channel_id, message_id)` key. Pending messages are
retained on network/API errors and retried on later scheduled runs. Site
delivery stays off unless both API variables are configured. The Laravel
endpoint is not implemented yet, so leave those values empty. No listing is
published by this receiver.
