<?php

$source = (string)file_get_contents(dirname(__DIR__) . '/erp/model/cron/order.php');
if (!str_contains($source, 'SELECT product_id,model,quantity,price,total')) {
    fwrite(STDERR, "FAIL: international order payload must export product_id with every order line.\n");
    exit(1);
}

fwrite(STDOUT, "PASS: international order payload includes the site product_id.\n");
