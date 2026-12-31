# DigiStocki Telegram price reader

Python 3.11 + Telethon worker for Telerun. When started, it reads the current
admin-authorized Telegram channel list from DigiStocki and polls only those
channels immediately, then every five minutes by default. It stays
alive until the user stops the Telerun process. The interval can be changed
with `POLL_INTERVAL_SECONDS`. Messages are stored durably in SQLite with
per-channel cursors. On first encounter with a channel it records the latest
message ID and deliberately skips old posts. The one-message backfill test mode
has been removed from the worker.

## Configure

Copy `.env.example` to `.env` for local use and fill Telegram API ID/hash and
the authorized account phone number. Configure the DigiStocki API URL and
token. The channel registry URL is derived automatically from the message
ingest URL, or can be explicitly set with `DIGISTOCKI_CHANNELS_API_URL`. Add
secrets through the host's secret/environment settings in Telerun. Keep
`TELEGRAM_SESSION_PATH` and `DATABASE_PATH` on persistent storage.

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
code. Set `TELEGRAM_STRING_SESSION` as a Telerun secret using a session exported
locally from an authorized Telethon session. The session string is equivalent
to account credentials and must never be committed or pasted into chat. If
using a session file instead, its path must be on persistent storage.

On the Windows machine where the existing local session lives, run
`python export_session_to_clipboard.py` from this folder. The helper verifies
the existing session and copies the session string directly to the clipboard
without printing it. Paste it only into Telerun's secret value field, then
clear the clipboard. It will not request a new Telegram login code.
Select `bot.py` as Telerun's entry point. Start or stop the worker manually in
Telerun. The default polling interval is five minutes.

The queue has a unique `(channel_id, message_id)` key. The live channel registry
is authoritative. Static test channels and old backfill settings are ignored.
If the registry is unavailable, the worker polls no channels and sends no
queued messages that run. Pending messages are
retained on network/API errors and retried on later runs. Site delivery stays
off unless both API variables are configured. After the matching Laravel
endpoint is deployed, set `DIGISTOCKI_API_URL` to
`https://<site-host>/integrations/telegram/price-messages` and set the bearer
token as a Telerun secret. The receiver sends a one-message batch using the
Laravel endpoint's expected field names. Accepted messages are removed from
the local pending queue. This only puts source messages into the site's
admin-review inbox. It never creates or publishes a listing by itself.

## Persistent media cleanup

After each poll/delivery cycle, the worker removes local media files whose site
delivery was confirmed. It also removes unreferenced files older than
`MEDIA_ORPHAN_RETENTION_HOURS` (24 hours by default). Files attached to queued
messages are always preserved, even when old. Cleanup is limited to regular
files inside `telegram-media`; the SQLite queue, cursor data, and Telegram
session are not deleted. The worker logs the number of removed files and the
reclaimed size when anything is removed. Set the retention variable in Telerun
if a different orphan age is needed.
