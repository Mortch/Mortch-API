<?php
namespace Opencart\Erp\Model\Cron;
/**
 * Class Product
 *
 * Can be loaded using $this->load->model('product');
 *
 * @package Opencart\Api\Model
 */
class Product extends \Opencart\System\Engine\Model {

    private bool $retryProductSync = false;
    private string $syncCursorKey = 'product_delta_cursor';
    private int $syncBatchSize = 200;
    private int $syncMaxBatches = 20;


    /**
     * Currency
     *
     * @param string $default
     *
     * @return void
     */
    public function list(string $default = ''): void {

        $this->load->model('catalog/product');

        $product_list = $this->model_catalog_product->getProductsByModel();

        $curl = curl_init();

        curl_setopt($curl, CURLOPT_URL, 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml');
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_HEADER, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 30);
        curl_setopt($curl, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($curl);

        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);

        curl_close($curl);

        if ($status == 200) {
            $dom = new \DOMDocument('1.0', 'UTF-8');
            $dom->loadXml($response);

            $cube = $dom->getElementsByTagName('Cube')->item(0);

            $currencies = [];

            $currencies['EUR'] = 1.0000;

            foreach ($cube->getElementsByTagName('Cube') as $currency) {
                if ($currency->getAttribute('currency')) {
                    $currencies[$currency->getAttribute('currency')] = $currency->getAttribute('rate');
                }
            }

            if (count($currencies) > 1) {
                $this->load->model('localisation/currency');

                $results = $this->model_localisation_currency->getCurrencies();

                foreach ($results as $result) {
                    if (isset($currencies[$result['code']])) {
                        $from = $currencies['EUR'];

                        $to = $currencies[$result['code']];

                        $this->model_localisation_currency->editValueByCode($result['code'], 1 / ($currencies[$default] * ($from / $to)));
                    }
                }
            }

            $this->model_localisation_currency->editValueByCode($default, 1.00000);

            $this->cache->delete('currency');
        }
    }

    public function getProducts(): array {
        $query = $this->db->query("SELECT `p`.`model`,`p`.`weight`, `p`.`price`, `p`.`quantity`, `pd`.`name` FROM `" . DB_PREFIX . "product` `p` LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`p`.`product_id` = `pd`.`product_id`) where `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "';");
        return $query->rows;
    }

    public function editProduct(string $model): void {
        $sql = "UPDATE `" . DB_PREFIX . "product` SET `quantity` = '0', `erp_status` = '0', `erp_exist_status` = '0' WHERE `model`='" . $this->db->escape((string)$model) . "';";
//        $this->log->write($sql);
        $this->db->query($sql);
    }

    private function reconnectDatabase(): void {
        $this->registry->set('db', new \Opencart\System\Library\DB(
            DB_DRIVER,
            DB_HOSTNAME,
            DB_USERNAME,
            DB_PASSWORD,
            DB_DATABASE,
            DB_PORT,
            DB_SSL_KEY,
            DB_SSL_CERT,
            DB_SSL_CA
        ));
    }

    private function markProductsSynced(): void {
        $sql = "UPDATE `" . DB_PREFIX . "product` SET `erp_exist_status` = 1;";

        try {
            $this->db->query($sql);
        } catch (\Throwable $e) {
            $connection_error = false;

            foreach (['Error No: 2002', 'Error No: 2006', 'Error No: 2013'] as $error_code) {
                if (strpos($e->getMessage(), $error_code) !== false) {
                    $connection_error = true;
                    break;
                }
            }

            if (!$connection_error) {
                throw $e;
            }

            $this->log->write('pushProductList: database connection lost after API call, reconnecting');
            $this->reconnectDatabase();
            $this->db->query($sql);
        }
    }

    private function getSyncCursor(): array {
        $query = $this->db->query("SELECT `value` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = '" . $this->db->escape($this->syncCursorKey) . "' LIMIT 1");

        if (!$query->num_rows || trim((string)$query->row['value']) === '') {
            return [date('Y-m-d H:i:s', time() - 300), 0];
        }

        $parts = explode('|', (string)$query->row['value'], 2);

        return [$parts[0], isset($parts[1]) ? (int)$parts[1] : 0];
    }

    private function saveSyncCursor(string $date_modified, int $product_id): void {
        $value = $this->db->escape($date_modified . '|' . (int)$product_id);
        $this->db->query("REPLACE INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'config', `key` = '" . $this->db->escape($this->syncCursorKey) . "', `value` = '" . $value . "', `serialized` = '0'");
    }

    private function getProductDeltaBatch(string $cursor_date, int $cursor_product_id): array {
        $query = $this->db->query("SELECT p.`product_id`, p.`model`, p.`quantity`, p.`price`, p.`weight`, p.`status`, p.`date_modified`, pd.`name` FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (p.`product_id` = pd.`product_id` AND pd.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE p.`date_modified` > '" . $this->db->escape($cursor_date) . "' OR (p.`date_modified` = '" . $this->db->escape($cursor_date) . "' AND p.`product_id` > '" . (int)$cursor_product_id . "') ORDER BY p.`date_modified` ASC, p.`product_id` ASC LIMIT " . (int)$this->syncBatchSize);

        return $query->rows;
    }

    private function sendProductDelta(array $payload): ?array {
        $username = "erp_abroad";
        $this->load->model('user/api');

        $api_info = $this->model_user_api->getApiByUsername($username);
        if (!$api_info) {
            $this->log->write('pushProductList: api user ' . $username . ' not found or disabled');
            return null;
        }

        $http_host = "mortch.sunny-eis.com";
        $php_self = "/mortch_api_abroad.php";
        $sync_key = $api_info['key'];
        $call = "syncProductDelta";

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $time = time();
            $string = (string)$call . "\n";
            $string .= $username . "\n";
            $string .= (string)$http_host . "\n";
            $string .= (!empty($php_self) ? rtrim(dirname($php_self), '/') . '/' : '/') . "\n";
            $string .= md5(http_build_query($payload)) . "\n";
            $string .= $time . "\n";
            $signature = rawurlencode(base64_encode(hash_hmac('sha1', $string, $sync_key, 1)));
            $url = "http://" . $http_host . $php_self . "?call=" . $call . "&user_name=" . $username . "&time=" . $time . "&signature=" . $signature;

            $result = $this->curlRequest($url, "POST", $payload);
            if ($result !== null) {
                return $result;
            }
            if (!$this->retryProductSync) {
                return null;
            }
            if ($attempt < 3) {
                sleep($attempt * 5);
            }
        }

        return null;
    }

    public function pushProductList() {
        @set_time_limit(0);
        $this->db->query("SET SESSION wait_timeout = 900");

        list($cursor_date, $cursor_product_id) = $this->getSyncCursor();
        $processed = 0;

        for ($batch_index = 0; $batch_index < $this->syncMaxBatches; $batch_index++) {
            $product_list = $this->getProductDeltaBatch($cursor_date, $cursor_product_id);
            if (!$product_list) {
                break;
            }

            $products = [];
            foreach ($product_list as $product) {
                $products[] = [
                    'product_id' => (int)$product['product_id'],
                    'name' => $product['name'] ?: $product['model'],
                    'model' => $product['model'],
                    'price' => (float)$product['price'],
                    'weight' => (float)$product['weight'],
                    'quantity' => (int)$product['quantity'],
                    'status' => ((int)$product['status'] === 1 ? '在售' : '停售'),
                    'date_modified' => $product['date_modified']
                ];
            }

            $payload = [
                'products' => $products,
                'deleted_product_ids' => [],
                'cursor' => $cursor_date . '|' . $cursor_product_id
            ];

            if ($this->sendProductDelta($payload) === null) {
                $this->log->write('pushProductList: delta sync failed at ' . $cursor_date . '|' . $cursor_product_id);
                return false;
            }

            $last = end($product_list);
            $cursor_date = $last['date_modified'];
            $cursor_product_id = (int)$last['product_id'];
            $this->saveSyncCursor($cursor_date, $cursor_product_id);
            $processed += count($product_list);

            if (count($product_list) < $this->syncBatchSize) {
                break;
            }
        }

        if ($processed > 0) {
            $this->log->write('pushProductList: synced ' . $processed . ' changed products');
        }

        return true;
    }

    public function curlRequest($url,$method,$postData=null){
        $this->retryProductSync = false;

        $payload = json_encode($postData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($payload === false) {
            $this->log->write('pushProductList: request JSON encode failed: ' . json_last_error_msg());
            return null;
        }

        $curl = curl_init();
        curl_setopt_array($curl, array(
            CURLOPT_SSL_VERIFYPEER=>false,
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => array(
                'Connection: keep-alive',
                'Content-Type: application/json; charset=utf-8',
            ),
        ));

        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlErrno = curl_errno($curl);
        $curlError = curl_error($curl);
        $data = json_decode($response, true);
        $this->retryProductSync = $curlErrno > 0 || $httpCode == 0 || $httpCode >= 500;

        if ($data && isset($data['code']) && $data['code'] == 0){
            if (isset($data['data'])){
                return $data['data'];
            }else{
                $this->log->write('pushProductList response error: HTTP ' . $httpCode . ', code=0, missing data');
                return null;
            }

        }else{
            if (!is_array($data) || (isset($data['code']) && (int)$data['code'] >= 500)) {
                $this->retryProductSync = true;
            }

            if ($curlError){
                $this->log->write('pushProductList curl error ' . $curlErrno . ': ' . $curlError);
            }

            $message = is_array($data) && isset($data['code'])
                ? 'HTTP ' . $httpCode . ', code=' . (int)$data['code'] . ', msg=' . (isset($data['msg']) ? (string)$data['msg'] : '')
                : 'HTTP ' . $httpCode . ', invalid response, length=' . strlen((string)$response);

            $this->log->write('pushProductList response error: ' . $message);
            return null;
        }
    }

}
