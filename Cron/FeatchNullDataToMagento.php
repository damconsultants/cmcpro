<?php

namespace DamConsultants\Cmcpro\Cron;

use Exception;
use \Psr\Log\LoggerInterface;
use Magento\Framework\DB\Select;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Catalog\Model\ProductRepository;
use Magento\Catalog\Model\Product\Action;
use DamConsultants\Cmcpro\Model\CantoFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MetaPropertyCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoMediaTableCollectionFactory;

class FeatchNullDataToMagento
{
    /**
     * Default number of SKUs per batch when the "product SKU limit" config is empty
     */
    private const BATCH_SIZE = 20;

    /**
     * @var \Psr\Log\LoggerInterface
     */
    protected $logger;
    /**
     * @var $cantoMediaTable
     */
    protected $cantoMediaTable;
    /**
     * @var $cantoMediaTableCollectionFactory
     */
    protected $cantoMediaTableCollectionFactory;
    /**
     * @var $_productRepository
     */
    protected $_productRepository;
    /**
     * @var $datahelper
     */
    protected $datahelper;
    /**
     * @var $action
     */
    protected $action;
    /**
     * @var $_cantosycData
     */
    protected $_cantosycData;
    /**
     * @var $metaPropertyCollectionFactory
     */
    protected $metaPropertyCollectionFactory;
    /**
     * @var $storeManagerInterface
     */
    protected $storeManagerInterface;
    /**
     * @var $configWriter
     */
    protected $configWriter;
    /**
     * @var $resouce
     */
    protected $resouce;
    /**
     * @var $collectionFactory
     */
    protected $collectionFactory;
    /**
     * @var $canto
     */
    protected $canto;
    /**
     * @var $_resource
     */
    protected $_resource;

    /**
     * Featch Null Data To Magento
     * @param LoggerInterface $logger
     * @param ProductRepository $productRepository
     * @param \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory $collectionFactory
     * @param StoreManagerInterface $storeManagerInterface
     * @param \DamConsultants\Cmcpro\Helper\Data $DataHelper
     * @param \DamConsultants\Cmcpro\Model\CantoSycDataFactory $cantosycData
     * @param \DamConsultants\Cmcpro\Model\CantoMediaTableFactory $cantoMediaTable
     * @param CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory
     * @param Action $action
     * @param MetaPropertyCollectionFactory $metaPropertyCollectionFactory
     * @param CantoFactory $canto
     * @param \Magento\Framework\App\ResourceConnection $resource
     */
    public function __construct(
        LoggerInterface $logger,
        ProductRepository $productRepository,
        \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory $collectionFactory,
        StoreManagerInterface $storeManagerInterface,
        \DamConsultants\Cmcpro\Helper\Data $DataHelper,
        \DamConsultants\Cmcpro\Model\CantoSycDataFactory $cantosycData,
        \DamConsultants\Cmcpro\Model\CantoMediaTableFactory $cantoMediaTable,
        CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory,
        Action $action,
        MetaPropertyCollectionFactory $metaPropertyCollectionFactory,
        CantoFactory $canto,
        \Magento\Framework\App\ResourceConnection $resource
    ) {

        $this->logger = $logger;
        $this->_productRepository = $productRepository;
        $this->collectionFactory = $collectionFactory;
        $this->datahelper = $DataHelper;
        $this->action = $action;
        $this->_cantosycData = $cantosycData;
        $this->metaPropertyCollectionFactory = $metaPropertyCollectionFactory;
        $this->cantoMediaTable = $cantoMediaTable;
        $this->cantoMediaTableCollectionFactory = $cantoMediaTableCollectionFactory;
        $this->storeManagerInterface = $storeManagerInterface;
        $this->canto = $canto;
        $this->_resource = $resource;
    }

    /**
     * Execute
     *
     * Collects every pending SKU in Magento, then syncs them in batches of the configured
     * product SKU limit (default BATCH_SIZE when the config is empty).
     *
     * @return boolean
     */
    public function execute()
    {
        $enable = $this->datahelper->getFetchCronEnable();
        if (!$enable) {
            return false;
        }

        $all_skus = $this->getPendingSkus();
        if (empty($all_skus)) {
            return true;
        }

        $property_id = null;
        $collection = $this->metaPropertyCollectionFactory->create()->getData();
        $meta_properties = $this->getMetaPropertiesCollection($collection);
        $collection_value = $meta_properties['collection_data_value'];
        $collection_slug_val = $meta_properties['collection_data_slug_val'];

        $batch_size = (int)$this->datahelper->getFetchProductSkuLimitConfig();
        if ($batch_size <= 0) {
            $batch_size = self::BATCH_SIZE;
        }

        $batches = array_chunk($all_skus, $batch_size);
        $total_batches = count($batches);
        foreach ($batches as $batch_index => $sku_batch) {
            foreach ($sku_batch as $sku) {
                if ($sku === null || trim((string)$sku) === "") {
                    continue;
                }
                try {
                    $this->processSku($sku, $property_id, $collection_value, $collection_slug_val);
                } catch (\Throwable $e) {
                    // one bad SKU must not stop the remaining batches
                    $this->logger->error(
                        'Cmcpro fetch cron: SKU ' . $sku . ' failed: ' . $e->getMessage()
                    );
                }
            }
            // release products cached by the repository so memory stays flat across batches
            $this->_productRepository->cleanCache();
            $this->logger->info(
                'Cmcpro fetch cron: batch ' . ($batch_index + 1) . '/' . $total_batches
                . ' done (' . count($sku_batch) . ' SKUs)'
            );
        }
        return true;
    }

    /**
     * Get every enabled, non-configurable SKU that still has no Cmcpro media or document
     * and has not been synced by the cron yet. Only the SKU column is fetched.
     *
     * @return array
     */
    private function getPendingSkus(): array
    {
        $product_collection = $this->collectionFactory->create();
        $product_collection
            ->addAttributeToFilter('status', \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED)
            ->addAttributeToFilter(
                [
                    ['attribute' => 'canto_multi_img', 'null' => true],
                    ['attribute' => 'canto_document', 'null' => true]
                ]
            )
            ->addAttributeToFilter(
                [
                    ['attribute' => 'canto_cron_sync', 'null' => true]
                ]
            )
            ->addAttributeToFilter('type_id', ['neq' => "configurable"]);

        $select = clone $product_collection->getSelect();
        $select->reset(Select::COLUMNS)
            ->reset(Select::ORDER)
            ->reset(Select::LIMIT_COUNT)
            ->reset(Select::LIMIT_OFFSET)
            ->columns(['sku' => 'e.sku'])
            ->distinct(true)
            ->order('e.entity_id ASC');

        return $product_collection->getConnection()->fetchCol($select);
    }

    /**
     * Fetch Cmcpro data for one SKU and sync it, logging and resetting on failure
     *
     * @param string $sku
     * @param mixed $property_id
     * @param array $collection_value
     * @param array $collection_slug_val
     * @return void
     */
    private function processSku($sku, $property_id, $collection_value, $collection_slug_val)
    {
        $bd_sku = trim(preg_replace('/[^A-Za-z0-9-]/', '_', $sku));
        $get_data = $this->datahelper->getImageSyncWithProperties($bd_sku, $property_id, $collection_value);
        if (empty($get_data) || !$this->getIsJSON($get_data)) {
            $this->logFailureAndReset($sku, "Something problem in DAM side please contact to developer.");
            return;
        }

        $respon_array = json_decode($get_data, true);
        if (($respon_array['status'] ?? 0) != 1) {
            $this->logFailureAndReset($sku, $respon_array['message'] ?? 'Please Select The Metaproperty First.....');
            return;
        }

        $assets = $respon_array['data']['results'] ?? [];
        if (empty($assets)) {
            $this->logFailureAndReset($sku, 'No assets found in Cmcpro for this SKU.');
            return;
        }

        try {
            $this->getDataItem($assets, $collection_slug_val, $sku);
        } catch (Exception $e) {
            $this->logFailureAndReset($sku, $e->getMessage());
        }
    }

    /**
     * Write a failure row to the sync log and clear the product's Cmcpro attributes
     *
     * @param string $sku
     * @param mixed $message
     * @return void
     */
    private function logFailureAndReset($sku, $message)
    {
        $insert_data = [
            "sku" => $sku,
            "message" => $message,
            "data_type" => "",
            'media_id' => "",
            'remove_for_magento' => '',
            'added_on_cron_compactview' => '',
            "lable" => "0"
        ];
        $this->getInsertDataTable($insert_data);
        $this->resetProductAttributes($sku);
    }

    /**
     * Get Meta Properties Collection
     *
     * @param array $collection
     * @return array $response_array
     */
    public function getMetaPropertiesCollection($collection)
    {
        $collection_data_value = [];
        $collection_data_slug_val = [];
        if (count($collection) >= 1) {
            foreach ($collection as $key => $collection_value) {
                $collection_data_value[] = [
                    'id' => $collection_value['id'],
                    'property_name' => $collection_value['property_name'],
                    'property_id' => $collection_value['property_id'],
                    'magento_attribute' => $collection_value['magento_attribute'],
                    'attribute_id' => $collection_value['attribute_id'],
                    'canto_property_slug' => $collection_value['canto_property_slug'],
                    'system_slug' => $collection_value['system_slug'],
                    'system_name' => $collection_value['system_name']
                ];
                $collection_data_slug_val[$collection_value['system_slug']] = [
                    'canto_property_slug' => $collection_value['system_slug'],
                    'property_name' => $collection_value['property_name'],
                ];
            }
        }
        $response_array = [
            "collection_data_value" => $collection_data_value,
            "collection_data_slug_val" => $collection_data_slug_val
        ];
        return $response_array;
    }

    /**
     * Is int
     *
     * @return $this
     */
    public function getMyStoreId()
    {
        $storeId = $this->storeManagerInterface->getStore()->getId();
        return $storeId;
    }

    /**
     * Is Json
     *
     * @param string $string
     * @return $this
     */
    public function getIsJSON($string)
    {
        return ((json_decode($string)) === null) ? false : true;
    }

    /**
     * Is Json
     *
     * @param array $insert_data
     * @return $this
     */
    public function getInsertDataTable($insert_data)
    {
        $model = $this->_cantosycData->create();
        $data_image_data = [
            'sku' => $insert_data['sku'],
            'canto_data' =>$insert_data['message'],
            'canto_data_type' => $insert_data['data_type'],
            'media_id' => $insert_data['media_id'],
            'remove_for_magento' => $insert_data['remove_for_magento'],
            'added_on_cron_compactview' => $insert_data['added_on_cron_compactview'],
            'lable' => $insert_data['lable']
        ];

        $model->setData($data_image_data);
        $model->save();
    }

    /**
     * Is Json
     *
     * @param string $sku
     * @param string $m_id
     * @param string $product_ids
     * @param string $storeId
     * @return $this
     */
    public function getInsertMedaiDataTable($sku, $m_id, $product_ids, $storeId)
    {
        $model = $this->cantoMediaTable->create();
        $modelcollection = $this->cantoMediaTableCollectionFactory->create();
        $modelcollection->addFieldToFilter('sku', ['eq' => [$sku]])->load();
        $table_m_id = [];
        if (!empty($modelcollection)) {
            foreach ($modelcollection as $mdata) {
                $table_m_id[] = $mdata['media_id'];
            }
        }
        $media_diff = array_diff($m_id, $table_m_id);
        foreach ($media_diff as $new_data) {
            $data_image_data = [
                'sku' => $sku,
                'media_id' => trim($new_data),
                'status' => "1",
            ];
            $model->setData($data_image_data);
            $model->save();
        }
        $updated_values = [
            'canto_delete_cron' => 1
        ];
        $this->action->updateAttributes(
            [$product_ids],
            $updated_values,
            $storeId
        );
    }

    /**
     * Is Json
     *
     * @param array $sku
     * @param string $media_id
     * @return $this
     */
    public function getDeleteMedaiDataTable($sku, $media_id)
    {
        $model = $this->cantoMediaTableCollectionFactory->create()->addFieldToFilter('sku', ['eq' => [$sku]])->load();
        foreach ($model as $mdata) {
            if ($mdata['media_id'] != $media_id) {
                $this->cantoMediaTable->create()->load($mdata['id'])->delete();
            }
        }
    }

    /**
     * Get Data Item
     *
     * @param array $assets
     * @param array $collection_data_slug_val
     * @param string $current_sku
     */
    public function getDataItem($assets, $collection_data_slug_val, $current_sku)
    {
        $data_arr = [];
        $data_val_arr = [];
        $role_added = false;
        foreach ($assets as $asset) {
            $entry = $this->buildAssetItem($asset, $collection_data_slug_val, $current_sku);
            if ($entry === null) {
                continue;
            }
            if ($entry['type'] == "image" && !$role_added) {
                $entry['magento_image_role'] = ["Base", "Small", "Thumbnail", "Swatch"];
                $role_added = true;
            }
            $data_arr[] = $current_sku;
            $data_val_arr[] = $entry;
        }
        if (count($data_arr) > 0) {
            $this->getProcessItem($data_arr, $data_val_arr);
        }
    }

    /**
     * Build one asset entry (image, video or document); null for a document without a URL
     *
     * @param array $asset
     * @param array $collection_data_slug_val
     * @param string $current_sku
     * @return array|null
     */
    private function buildAssetItem($asset, $collection_data_slug_val, $current_sku)
    {
        $asset_url = $asset['url'] ?? [];
        $additional = $asset['additional'] ?? [];
        $alt_property = $collection_data_slug_val['alt_text']['property_name'] ?? '';

        $alt_text = $additional[$alt_property] ?? ($asset['altText'] ?? '');
        if (is_array($alt_text)) {
            $alt_text = implode(' ', $alt_text);
        }
        $alt_text = trim((string)$alt_text);

        $item = [
            "sku" => $current_sku,
            'magento_image_role' => [],
            'image_alt_text' => [($alt_text !== '' ? $alt_text : '###') . "\n"],
            'canto_media_id_new' => [$asset['id']]
        ];

        if ($asset['scheme'] == "image") {
            $item['url'] = [($asset_url['directUrlPreview'] ?? "") . "\n"];
            $item['type'] = "image";
            return $item;
        }

        if ($asset['scheme'] == "video") {
            $video_link = ($asset_url['directUrlPreviewPlay'] ?? "")
                . '@@' . ($asset_url['directUrlPreview'] ?? "");
            $item['url'] = [$video_link . "\n"];
            $item['type'] = "video";
            return $item;
        }

        if (empty($asset_url['directUrlOriginal'])) {
            return null;
        }
        $item['url'] = [$asset_url['directUrlOriginal'] . '??' . ($asset['name'] ?? '') . "\n"];
        $item['type'] = "document";
        return $item;
    }

    /**
     * Get Process Item
     *
     * @param array $data_arr
     * @param array $data_val_arr
     */
    public function getProcessItem($data_arr, $data_val_arr)
    {
        $image_value_details_role = [];
        $temp_arr = [];
        $types = [];
        foreach ($data_arr as $key => $skus) {
            $temp_arr[$skus][] =  implode("", $data_val_arr[$key]["url"]);
            $image_value_details_role[$skus][] = $data_val_arr[$key]["magento_image_role"];
            $image_alt_text[$skus][] = implode("", $data_val_arr[$key]["image_alt_text"]);
            $byn_md_id_new[$skus][] = implode("", $data_val_arr[$key]["canto_media_id_new"]);
            $types[] = $data_val_arr[$key]['type'];
        }
        $types = array_unique($types);
        foreach ($temp_arr as $product_sku_key => $image_value) {
            $img_json = implode("", $image_value);
            $mg_role = $image_value_details_role[$product_sku_key];
            $image_alt_text_value = implode("", $image_alt_text[$product_sku_key]);
            $this->getUpdateImage(
                $img_json,
                $product_sku_key,
                $mg_role,
                $image_alt_text_value,
                $byn_md_id_new,
                $types,
            );
        }
    }

    /**
     * Upate Item
     *
     * @return $this
     * @param string $img_json
     * @param string $product_sku_key
     * @param string $mg_img_role_option
     * @param string $img_alt_text
     * @param string $canto_media_ids
     * @param array $types
     */
    public function getUpdateImage(
        $img_json,
        $product_sku_key,
        $mg_img_role_option,
        $img_alt_text,
        $canto_media_ids,
        $types
    ) {
        $model = $this->_cantosycData->create();
        try {
            $storeId = $this->storeManagerInterface->getStore()->getId();
            $_product = $this->_productRepository->get($product_sku_key);
            $product_ids = $_product->getId();
            $image_value = $_product->getCantoMultiImg();
            $doc_value = $_product->getCantoDocument();
            $canto_media_id = $canto_media_ids[$product_sku_key];
            if ((in_array("image", $types) || in_array("video", $types)) && empty($image_value)) {
                $this->syncImagesAndVideos(
                    $img_json,
                    $img_alt_text,
                    $mg_img_role_option,
                    $canto_media_id,
                    $product_sku_key,
                    $product_ids,
                    $storeId
                );
            }
            if (in_array("document", $types) && empty($doc_value)) {
                $this->syncDocuments(
                    $img_json,
                    $canto_media_id,
                    $product_sku_key,
                    $product_ids,
                    $storeId
                );
            }
        } catch (Exception $e) {
            $insert_data = [
                "sku" => $product_sku_key,
                "message" => $e->getMessage(),
                "data_type" => "",
                'media_id' => "",
                'remove_for_magento' => '',
                'added_on_cron_compactview' => '',
                "lable" => "0"
            ];
            $this->getInsertDataTable($insert_data);
        }
    }

    /**
     * Save images and videos to canto_multi_img for a product that has none yet
     *
     * @param string $img_json
     * @param string $img_alt_text
     * @param array $mg_img_role_option
     * @param array $canto_media_id
     * @param string $product_sku_key
     * @param mixed $product_ids
     * @param mixed $storeId
     * @return void
     */
    private function syncImagesAndVideos(
        $img_json,
        $img_alt_text,
        $mg_img_role_option,
        $canto_media_id,
        $product_sku_key,
        $product_ids,
        $storeId
    ) {
        $image_detail = [];
        $video_detail = [];
        $new_image_array = explode("\n", $img_json);
        $new_alttext_array = explode("\n", $img_alt_text);
        $new_magento_role_option_array = $mg_img_role_option;
        foreach ($new_image_array as $vv => $image_line) {
            if (trim($image_line) == "" || $image_line == "no image") {
                continue;
            }
            $img_altText_val = $this->getAltTextValue($new_alttext_array, $vv);
            $curt_img_role = $this->getCurrentImageRole($new_magento_role_option_array, $vv);
            $find_video = strpos($image_line, "@@");
            $find_doc = strpos($image_line, "??");
            if (!$find_video && !$find_doc) {
                $image_detail[] = [
                    "item_url" => $image_line,
                    "alt_text" => $img_altText_val,
                    "image_role" => $curt_img_role,
                    "item_type" => 'IMAGE',
                    "thum_url" => $image_line,
                    "canto_md_id" => $canto_media_id[$vv],
                    "is_import" => 0
                ];
                $data_image_data = [
                    'sku' => $product_sku_key,
                    'message' => $image_line,
                    'data_type' => '1',
                    'media_id' => $canto_media_id[$vv],
                    'remove_for_magento' => '1',
                    'added_on_cron_compactview' => '1',
                    'lable' => 1
                ];
                $this->getInsertDataTable($data_image_data);
            } elseif ($find_video) {
                $item_url = explode("@@", $image_line);
                $thum_url = explode("@@", $image_line);
                $media_video_explode = explode("/", $item_url[0]);

                $video_detail[] = [
                    "item_url" => $item_url[0],
                    "image_role" => null,
                    "item_type" => 'VIDEO',
                    "thum_url" => $thum_url[1],
                    "canto_md_id" => $canto_media_id[$vv]
                ];
                $data_video_data = [
                    'sku' => $product_sku_key,
                    'message' => $item_url[0],
                    'data_type' => '3',
                    'media_id' => $media_video_explode[5] ?? $canto_media_id[$vv],
                    'remove_for_magento' => '1',
                    'added_on_cron_compactview' => '1',
                    'lable' => 1
                ];
                $this->getInsertDataTable($data_video_data);
            }
            $image_detail = $this->stripRolesFromEarlierImages($image_detail, $new_magento_role_option_array, $vv);
        }
        $image_detail = $this->applyDefaultBaseRoles($image_detail);
        $image_detail = $this->removePlaceholderRoles($image_detail);
        $marge = array_merge($image_detail, $video_detail);
        $m_id = [];
        foreach ($marge as $img) {
            $type[] = $img['item_type'];
            $m_id[] = $img['canto_md_id'];
            $this->getDeleteMedaiDataTable($product_sku_key, $img['canto_md_id']);
        }
        $this->getInsertMedaiDataTable($product_sku_key, $m_id, $product_ids, $storeId);

        $flag = $this->getMediaFlag($type);
        $new_value_array = json_encode($marge, true);
        $updated_values = [
            'canto_multi_img' => $new_value_array,
            'canto_isMain' => $flag,
            'canto_cron_sync' => 1,
            'use_canto_cdn' => 1
        ];
        $this->action->updateAttributes(
            [$product_ids],
            $updated_values,
            $storeId
        );
    }

    /**
     * Save documents to canto_document for a product that has none yet
     *
     * @param string $img_json
     * @param array $canto_media_id
     * @param string $product_sku_key
     * @param mixed $product_ids
     * @param mixed $storeId
     * @return void
     */
    private function syncDocuments($img_json, $canto_media_id, $product_sku_key, $product_ids, $storeId)
    {
        $new_doc_array = explode("\n", $img_json);
        $doc_detail = [];
        foreach ($new_doc_array as $vv => $doc_line) {
            $find_doc = strpos($doc_line, "??");
            if (!$find_doc) {
                continue;
            }
            $doc_parts = explode("??", $doc_line);
            if (!isset($doc_parts[1]) || !isset($canto_media_id[$vv])) {
                continue;
            }
            $doc_detail[] = [
                "item_url" => $doc_parts[0],
                "item_type" => 'DOCUMENT',
                "doc_name" => $doc_parts[1],
                "canto_md_id" => $canto_media_id[$vv]
            ];
            $data_doc_value = [
                'sku' => $product_sku_key,
                'message' => $doc_parts[0],
                'data_type' => '2',
                'media_id' => $canto_media_id[$vv],
                'remove_for_magento' => '1',
                'added_on_cron_compactview' => '1',
                'lable' => 1
            ];
            $this->getInsertDataTable($data_doc_value);
        }
        $new_value_array = json_encode($doc_detail, true);
        $this->action->updateAttributes(
            [$product_ids],
            ['canto_document' => $new_value_array, 'canto_cron_sync' => 1],
            $storeId
        );
    }

    /**
     * Alt text for a line, or "" when missing / placeholder / blank
     *
     * @param array $new_alttext_array
     * @param int|string $vv
     * @return string
     */
    private function getAltTextValue($new_alttext_array, $vv)
    {
        $img_altText_val = "";
        if (isset($new_alttext_array[$vv])
            && $new_alttext_array[$vv] != "###"
            && strlen(trim($new_alttext_array[$vv])) > 0
        ) {
            $img_altText_val = $new_alttext_array[$vv];
        }
        return $img_altText_val;
    }

    /**
     * Role(s) for a line, or [] when it is the placeholder
     *
     * @param array $new_magento_role_option_array
     * @param int|string $vv
     * @return mixed
     */
    private function getCurrentImageRole($new_magento_role_option_array, $vv)
    {
        $curt_img_role = [];
        if ($new_magento_role_option_array[$vv] != "###") {
            $curt_img_role = $new_magento_role_option_array[$vv];
        }
        return $curt_img_role;
    }

    /**
     * Remove the roles at $roleKey from every IMAGE entry except the last one
     *
     * @param array $details
     * @param array $roleOptions
     * @param mixed $roleKey
     * @return array
     */
    private function stripRolesFromEarlierImages($details, $roleOptions, $roleKey)
    {
        $total = count($details);
        if ($total <= 1) {
            return $details;
        }
        foreach ($details as $nn => $n_img) {
            if ($n_img['item_type'] != "IMAGE" || $nn == ($total - 1)) {
                continue;
            }
            if ($roleOptions[$roleKey] == "###") {
                continue;
            }
            $new_mg_role_array = (array)$roleOptions[$roleKey];
            if (count($n_img["image_role"]) > 0 && count($new_mg_role_array) > 0) {
                $details[$nn]["image_role"] = array_diff($n_img["image_role"], $new_mg_role_array);
            }
        }
        return $details;
    }

    /**
     * When no image has the Base role, give placeholder entries the default roles
     *
     * @param array $image_detail
     * @return array
     */
    private function applyDefaultBaseRoles($image_detail)
    {
        $replacementRoles = ["Base", "Small", "Swatch", "Thumbnail"];
        $flags = true;
        foreach ($image_detail as &$item) {
            if (in_array('Base', $item['image_role'])) {
                $flags = false;
            }
        }
        foreach ($image_detail as &$item) {
            if ($flags && isset($item['image_role']) && is_array($item['image_role'])) {
                $containsPlaceholder = in_array("###\n", $item['image_role']);
                $hasAllReplacementRoles = empty(array_diff($replacementRoles, $item['image_role']));
                if ($hasAllReplacementRoles) {
                    break;
                }
                if ($containsPlaceholder && !$hasAllReplacementRoles) {
                    $item['image_role'] = $replacementRoles;
                }
            }
        }
        unset($item);
        return $image_detail;
    }

    /**
     * Clean out "###" from image_role
     *
     * @param array $image_detail
     * @return array
     */
    private function removePlaceholderRoles($image_detail)
    {
        foreach ($image_detail as &$items) {
            if (isset($items['image_role']) && is_array($items['image_role'])) {
                $items['image_role'] = array_values(array_filter(
                    $items['image_role'],
                    fn($role) => trim($role) !== '###'
                ));
            }
        }
        unset($items);
        return $image_detail;
    }

    /**
     * Media flag: 1 = images and videos, 2 = images only, 3 = videos only, 0 = none
     *
     * @param array $type
     * @return int
     */
    private function getMediaFlag($type)
    {
        $flag = 0;
        if (in_array("IMAGE", $type) && in_array("VIDEO", $type)) {
            $flag = 1;
        } elseif (in_array("IMAGE", $type)) {
            $flag = 2;
        } elseif (in_array("VIDEO", $type)) {
            $flag = 3;
        }
        return $flag;
    }

    /**
     * Reset the empty Cmcpro attributes when a sync fails.
     *
     * @param string $sku
     */
    public function resetProductAttributes($sku)
    {
        try {
            $storeId = $this->getMyStoreId();
            $_product = $this->_productRepository->get($sku);
            $product_ids = $_product->getId();

            $updated_values = [
                'canto_multi_img' => null,
                'canto_isMain' => null,
                'canto_document' => null
            ];

            $this->action->updateAttributes(
                [$product_ids],
                $updated_values,
                $storeId
            );
        } catch (Exception $e) {
            $this->logger->warning('Unable to reset Cmcpro attributes for SKU ' . $sku . ': ' . $e->getMessage());
        }
    }
}