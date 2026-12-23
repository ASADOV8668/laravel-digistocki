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

`--authorize` is an interactive one-time step. Telerun's Run button does not
provide interactive stdin, so an unauthenticated run cannot request a login
code. Set `TELEGRAM_SESSION_STRING` as a Telerun secret using a session exported
locally from an authorized Telethon session. The session string is equivalent
to account credentials and must never be committed or pasted into chat. If
using a session file instead, its path must be on persistent storage.

On the Windows machine where the existing local session lives, run
`python export_session_to_clipboard.py` from this folder. The helper verifies
the existing session and copies the session string directly to the clipboard
without printing it. Paste it only into Telerun's secret value field, then
clear the clipboard. It will not request a new Telegram login code.
Schedule `python main.py` every two hours only after session authentication and
persistent SQLite behavior have been verified.
On platforms that start a selected Python file from a Run button, select
`bot.py` as the entry point.

The queue has a unique `(channel_id, message_id)` key. Pending messages are
retained on network/API errors and retried on later scheduled runs. Site
delivery stays off unless both API variables are configured. The Laravel
endpoint is not implemented yet, so leave those values empty. No listing is
published by this receiver.
