<?php

$root = dirname(__DIR__);
$source = (string)file_get_contents($root . '/erp/model/cron/product.php');
$model = (string)file_get_contents($root . '/catalog/model/sync/product.php');
$failures = [];

$checks = [
    [$source, 'syncProductDelta', 'delta endpoint'],
    [$source, 'product_delta_cursor', 'sync cursor'],
    [$source, 'getProductDeltaBatch', 'delta query'],
    [$source, "'product_id' => (int)\$product['product_id']", 'product_id payload'],
    [$source, "'deleted_product_ids' => []", 'explicit deletion payload'],
    [$model, "\$data['erp_status'] = trim((string)\$data['status']) === '在售' ? 1 : 0", 'ERP status mapping']
];

foreach ($checks as $check) {
    if (!str_contains($check[0], $check[1])) {
        $failures[] = 'Missing ' . $check[2];
    }
}

if (str_contains($source, '$call = "getProductList"')) {
    $failures[] = 'Full catalog call is still active';
}

if ($failures) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "PASS: international product sync uses product_id deltas and explicit deletions.\n");
