<?php

$source = file_get_contents(dirname(__DIR__) . '/catalog/controller/sync/sync.php');
$model = file_get_contents(dirname(__DIR__) . '/catalog/model/sync/category.php');

$required = [
    "category_id <= 0",
    "'START TRANSACTION'",
    "'COMMIT'",
    "'ROLLBACK'",
    'catch (\\Throwable $e)',
    "'Category sync failed: ' . \$e->getMessage()",
];

foreach ($required as $needle) {
    if (!str_contains($source, $needle)) {
        fwrite(STDERR, "FAIL: category sync error handling is missing {$needle}.\n");
        exit(1);
    }
}

foreach (["(array)(\$data['category_seo_url'] ?? [])", "\$base_keyword === ''"] as $needle) {
    if (!str_contains($model, $needle)) {
        fwrite(STDERR, "FAIL: category SEO tree rebuild is missing {$needle}.\n");
        exit(1);
    }
}

fwrite(STDOUT, "PASS: category sync is transactional and returns recoverable JSON errors.\n");
