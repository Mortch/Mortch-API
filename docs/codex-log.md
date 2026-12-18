### 2026-12-11 12:47 +08:00 - Include site product IDs in international order exports

- Goal: Stop EIS from matching imported international order lines by model text.
- Decision: Export `product_id` from the international cron order model while preserving the existing model, quantity, price, and total payload.
- Core files: `erp/model/cron/order.php`, `tests/order_product_id_payload_test.php`, `docs/codex-log.md`.
- Verification: PHP 8.2 syntax checks and the complete international API test suite passed.

### 2026-12-18 08:14 +08:00 - Sync storefront status with international product sync

- Goal: Mirror the domestic site product enabled/disabled status to the international product.
- Decision: Normalize numeric `0/1` (and boolean) `status` values and write them to `product.status`; preserve the existing status when it is absent, and keep ERP status flags separate.
- Core files: `catalog/model/sync/product.php`, `tests/product_storefront_status_sync_test.php`, `docs/codex-log.md`.
- Verification: PHP syntax checks, the new storefront status sync test, and existing product/order payload tests passed.
