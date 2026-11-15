<?php
namespace Opencart\Catalog\Controller\Sync;
/**
 * Class Product
 *
 * Can be loaded using $this->load->controller('catalog/product');
 *
 * @package Opencart\Api\Controller\Catalog
 */
class Sync extends \Opencart\System\Engine\Controller {

    /**
     * Index
     *
     * @return void
     */
    public function category(): void {
        $this->load->language('sync/sync');

        $json = [];
        $category_info = $this->request->post;
        $category_id = (int)($category_info['category_id'] ?? 0);

        if (!$category_info) {
            $json['code'] = 1;
            $json['error'] = $this->language->get('error_warning');
        } elseif ($category_id <= 0) {
            $json['code'] = 1;
            $json['error'] = 'category_id is missing in the posted data';
        }

        if (!$json) {
            try {
                $this->load->model('sync/category');
                $this->db->query('START TRANSACTION');

                $category_data = $this->model_sync_category->getCategoryByCategoryId($category_id);

                if ($category_data) {
                    $this->model_sync_category->editCategory($category_id, $category_info);
                } else {
                    $this->model_sync_category->addCategory($category_info);
                }

                $this->db->query('COMMIT');
                $json['code'] = 0;
                $json['success'] = $this->language->get('text_success');
            } catch (\Throwable $e) {
                try {
                    $this->db->query('ROLLBACK');
                } catch (\Throwable $rollback_error) {
                    $this->log->write('Sync category rollback failed: ' . $rollback_error->getMessage());
                }

                $this->log->write('Sync category failed for category_id ' . $category_id . ': ' . $e->getMessage());
                $json['code'] = 1;
                $json['error'] = 'Category sync failed: ' . $e->getMessage();
            }
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

	/**
	 * Index
	 *
	 * @return void
	 */
	public function product(): void {
        $this->load->language('sync/sync');


        $json = [];

        $product_info = $this->request->post;
        if(!$product_info){
            $json['code'] = 1;
            $json['error'] = $this->language->get('error_warning');
        }

        if (!$json) {
            try {
                $this->load->model('sync/product');

                if (isset($product_info['product_id']) && $product_info['product_id']) {
                    $product_data = $this->model_sync_product->getProductByProductId($product_info['product_id']);
                    if($product_data){
                        $this->model_sync_product->editProduct($product_info['product_id'], $product_info);
                    }else{
                        $this->model_sync_product->addProduct($product_info);
                    }
                    $json['code'] = 0;
                    $json['success'] = $this->language->get('text_success');
                } else {
                    $json['code'] = 1;
                    $json['error'] = 'product_id is missing in the posted data';
                }
            } catch (\Throwable $e) {
                $this->log->write('Sync product failed: ' . $e->getMessage());

                $json['code'] = 1;
                $json['error'] = 'Sync product failed: ' . $e->getMessage();
            }
        }



        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
	}

    /**
     * Index
     *
     * @return void
     */
    public function atlas(): void {
        $this->load->language('sync/sync');


        $json = [];

        $atlas_info = $this->request->post;
        if(!$atlas_info){
            $json['code'] = 1;
            $json['error'] = $this->language->get('error_warning');
        }

        if (!$json) {
            $this->load->model('sync/atlas');

            if ($atlas_info['atlas_id']) {
                $atlas_data = $this->model_sync_atlas->getAtlasByAtlasId($atlas_info['atlas_id']);
                if($atlas_data){
                    $this->model_sync_atlas->editAtlas($atlas_info['atlas_id'], $atlas_info);
                }else{
                    $this->model_sync_atlas->addAtlas($atlas_info);
                }
            }
            $json['code'] = 0;
            $json['success'] = $this->language->get('text_success');
        }



        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    public function vehicle(): void {
        $this->load->language('sync/sync');

        $json = [];
        $vehicle_info = $this->request->post;
        $vid = (int)($vehicle_info['vid'] ?? 0);

        if (!$vehicle_info || !$vid) {
            $json['code'] = 1;
            $json['error'] = 'vid is missing in the posted data';
        } else {
            try {
                $this->load->model('sync/vehicle');
                $this->model_sync_vehicle->syncVehicle($vid, $vehicle_info);
                $json['code'] = 0;
                $json['success'] = $this->language->get('text_success');
            } catch (\Throwable $e) {
                $this->log->write('Sync vehicle failed: ' . $e->getMessage());
                $json['code'] = 1;
                $json['error'] = 'Sync vehicle failed: ' . $e->getMessage();
            }
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

}
