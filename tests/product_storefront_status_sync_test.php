<?php

namespace Opencart\System\Engine {
    class Model {
    }
}

namespace {
    $root = dirname(__DIR__);
    $source = (string)file_get_contents($root . '/catalog/model/sync/product.php');

    require_once $root . '/catalog/model/sync/product.php';

    $reflection = new ReflectionClass(\Opencart\Catalog\Model\Sync\Product::class);
    $model = $reflection->newInstanceWithoutConstructor();
    $normalize = $reflection->getMethod('normalizeStorefrontStatus');
    $normalize->setAccessible(true);

    if (
        $normalize->invoke($model, '1') !== 1
        || $normalize->invoke($model, '0') !== 0
        || $normalize->invoke($model, true) !== 1
        || $normalize->invoke($model, '在售') !== null
        || $normalize->invoke($model, null, 1) !== 1
    ) {
        fwrite(STDERR, "FAIL: storefront status normalization is incorrect.\n");
        exit(1);
    }

    $requirements = [
        '$data[\'status\'] = $this->normalizeStorefrontStatus($data[\'status\'] ?? null, 1);',
        '$storefront_status = $this->normalizeStorefrontStatus($data[\'status\'] ?? null);',
        'SELECT `status`, `erp_status`, `erp_stock_status_id`, `erp_exist_status`, `erp_exist_stock_status_id`',
        '`status` = \'" . (int)($storefront_status ?? 0) . "\'',
    ];

    foreach ($requirements as $needle) {
        if (!str_contains($source, $needle)) {
            fwrite(STDERR, "FAIL: storefront status is not written during international product sync.\n");
            exit(1);
        }
    }

    fwrite(STDOUT, "PASS: storefront status is normalized and synchronized to the international product.\n");
}
