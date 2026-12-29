# Price Lists

## First release

The public, read-only message feed is available at `/price-lists`. A store's approved seller can open **انتشار لیست قیمت** from the seller menu, submit text, review/edit recognized fields, and publish. Normal listing import remains on its existing route and flow.

Recognition is delegated to the store's configured `ListingImportParserRegistry` parser. Price-list publication only writes `price_lists`, `price_list_items`, and an immutable `price_list_publications` quota event. It does not create or update rows in `listings`.

Each item stores a catalog model/brand id when matched, a model-name snapshot, price in integer toman, selected attributes and separate searchable fields such as storage, RAM, color, battery and condition. This supports a future comparison page without changing the existing private chat or listing-price workflow.

The public feed filters by the city copied from the owning `seller_stores` row and only displays approved, enabled stores and active sellers. Results are paginated, searchable and hidden after the configured public age. Seller history remains available after the public freshness window. Seller hide and admin moderation change visibility only. They do not delete data and do not refund quota.

## Quota and security

The default quota is three successful publication events per seller in a rolling 24-hour UTC window. The publish operation locks the seller row, checks the event table and creates the list, item rows and event inside one transaction. A per-preview idempotency key and unique database constraint prevent retrying a request from publishing twice. Deleting a list would leave its event, and the migration protects populated tables from rollback.

Only the authenticated owner store can publish. Store and city ids are resolved server-side. Item models must be active catalog entries. Ambiguous price units require an explicit seller confirmation. The public view escapes seller content. Reporting is rate-limited and a report alone does not hide a list.

## Configuration

Set these environment variables, then rebuild the application configuration cache when changing production configuration.

- `PRICE_LISTS_ENABLED=true|false`
- `PRICE_LISTS_QUOTA_LIMIT=3`
- `PRICE_LISTS_QUOTA_WINDOW_HOURS=24`
- `PRICE_LISTS_PUBLIC_MAX_AGE_HOURS=24`
- `PRICE_LISTS_MAX_ROWS=100`
- `PRICE_LISTS_MAX_TEXT_LENGTH=40000`
- `PRICE_LISTS_PAGE_SIZE=12`

## Deferred work

- Cross-store price-comparison screen. The product id, storage, condition, battery and normalized toman amount are persisted for that screen.
- Store-follow notifications and target-price alerts.
- Asynchronous parsing for long price lists. The first release applies a bounded row/text size and uses the existing parser synchronously.
- Seller correction feedback and admin alias-approval workflow. Current parser suggestions remain available, but this feature does not create new global aliases.
- Broader edit operations after publication. Owners may hide a list, while the initial release does not permit editing published product prices.

## Rollback

Migration `2026_12_30_000300_create_price_list_tables` creates only new tables. Its `down()` intentionally throws if any new price-list, item, quota-event or report rows exist. Before rollback, export/archive those records and explicitly decide what should happen to quota history. With empty tables, rollback removes only the newly created tables. No Production migration or rollback is run automatically by this implementation.
