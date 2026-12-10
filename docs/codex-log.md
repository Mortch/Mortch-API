### 2026-12-10 15:17 +08:00 - Product sync uses product_id deltas

- Goal: Stop sending the full catalog to EIS and synchronize only changed products using the site `product_id`.
- Decision: Store a date/product cursor in the existing setting table, send bounded `syncProductDelta` batches, and keep deletion explicit through `deleted_product_ids`. Preserve the existing API response envelope and retry classification.
- Core files: `erp/model/cron/product.php`, `catalog/model/sync/product.php`, `tests/product_delta_sync_test.php`.
- Verification: PHP syntax checks passed; all repository tests passed; ERP status now maps `在售` to `erp_status=1` without coercing Chinese status strings to booleans.
