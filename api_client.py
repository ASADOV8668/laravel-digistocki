from __future__ import annotations

import json
import time
from urllib.error import HTTPError, URLError
from urllib.request import Request, urlopen

from storage import MessageStore


def deliver_pending(store: MessageStore, url: str | None, token: str | None, attempts: int = 3) -> int:
    if not url or not token:
        print("Site API is not configured; messages remain in the durable local queue.")
        return 0
    delivered = 0
    for item in store.queued():
        payload = {"messages": [{
            "channel_id": item["channel_id"],
            "channel_username": item["channel_username"],
            "message_id": item["message_id"],
            "date_utc": item["published_at"],
            "text": item["text"],
        }]}
        body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        for attempt in range(attempts):
            request = Request(url, data=body, method="POST", headers={
                "Authorization": f"Bearer {token}", "Content-Type": "application/json",
                "Idempotency-Key": f"telegram:{item['channel_id']}:{item['message_id']}",
            })
            try:
                with urlopen(request, timeout=20) as response:
                    if 200 <= response.status < 300:
                        store.delivered(item["channel_id"], item["message_id"])
                        delivered += 1
                        break
                    raise RuntimeError(f"API returned HTTP {response.status}")
            except (HTTPError, URLError, TimeoutError, RuntimeError) as exc:
                if attempt + 1 == attempts:
                    store.failed(item["channel_id"], item["message_id"], str(exc))
                    print(f"Delivery deferred for {item['channel_username']}:{item['message_id']}: {exc}")
                else:
                    time.sleep(2 ** attempt)
    return delivered
