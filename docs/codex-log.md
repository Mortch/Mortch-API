### 2026-12-11 12:47 +08:00 - Include site product IDs in international order exports

- Goal: Stop EIS from matching imported international order lines by model text.
- Decision: Export `product_id` from the international cron order model while preserving the existing model, quantity, price, and total payload.
- Core files: `erp/model/cron/order.php`, `tests/order_product_id_payload_test.php`, `docs/codex-log.md`.
- Verification: PHP 8.2 syntax checks and the complete international API test suite passed.
