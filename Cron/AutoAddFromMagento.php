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

class AutoAddFromMagento
{
    /**
     * Default number of SKUs per batch when the "product SKU limit" config is empty
     */
    private const BATCH_SIZE = 20;

    /**
     * Number of product ids per attribute-reset update
     */
    private const RESET_CHUNK_SIZE = 1000;

    /**
     * Hard cap of SKUs processed in one cron run
     */
    private const RUN_LIMIT = 100;

    /**
     * @var \Psr\Log\LoggerInterface
     */
    protected $logger;
    /**
     * @var \DamConsultants\Cmcpro\Model\AssetCache
     */
    protected $assetCache;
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
     * @var $_cantoAutoReplaceData
     */
    protected $_cantoAutoReplaceData;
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
     * @param \DamConsultants\Cmcpro\Model\CantoAutoReplaceDataFactory $cantoAutoReplaceData
     * @param DamConsultants\Cmcpro\Model\CantoMediaTableFactory $cantoMediaTable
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
        \DamConsultants\Cmcpro\Model\CantoAutoReplaceDataFactory $cantoAutoReplaceData,
        \DamConsultants\Cmcpro\Model\CantoMediaTableFactory $cantoMediaTable,
        CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory,
        Action $action,
        MetaPropertyCollectionFactory $metaPropertyCollectionFactory,
        CantoFactory $canto,
        \Magento\Framework\App\ResourceConnection $resource,
        \DamConsultants\Cmcpro\Model\AssetCache $assetCache
    ) {
        $this->logger = $logger;
        $this->_productRepository = $productRepository;
        $this->collectionFactory = $collectionFactory;
        $this->datahelper = $DataHelper;
        $this->action = $action;
        $this->_cantoAutoReplaceData = $cantoAutoReplaceData;
        $this->metaPropertyCollectionFactory = $metaPropertyCollectionFactory;
        $this->cantoMediaTable = $cantoMediaTable;
        $this->cantoMediaTableCollectionFactory = $cantoMediaTableCollectionFactory;
        $this->storeManagerInterface = $storeManagerInterface;
        $this->canto = $canto;
        $this->_resource = $resource;
        $this->assetCache = $assetCache;
    }

    /**
     * Execute
     *
     * Collects every pending SKU in Magento, then syncs them in batches of the configured
     * product SKU limit (default BATCH_SIZE when the config is empty). When nothing is
     * pending, canto_auto_replace is cleared so the next run starts a new cycle.
     *
     * @return boolean
     */
    public function execute()
    {
        $this->logger->info("Auto Add Image Value");
        $enable = $this->datahelper->getAutoCronEnable();
        if (!$enable) {
            return false;
        }

        $all_skus = $this->getPendingSkus();
        $this->logger->info("Auto replace pending SKUs => " . count($all_skus));

        if (empty($all_skus)) {
            $this->resetAutoReplaceAttribute();
            $this->logger->info("Cmcpro Auto Replace Attribute Null");
            return true;
        }

        $property_id = null;
        $collection = $this->metaPropertyCollectionFactory->create()->getData();
        $meta_properties = $this->getMetaPropertiesCollection($collection);
        $collection_value = $meta_properties['collection_data_value'];
        $collection_slug_val = $meta_properties['collection_data_slug_val'];

        $batch_size = (int)$this->datahelper->getAutoProductSkuLimitConfig();
        if ($batch_size <= 0) {
            $batch_size = self::BATCH_SIZE;
        }

        $batches = array_chunk($all_skus, $batch_size);
        $total_batches = count($batches);
        foreach ($batches as $batch_index => $sku_batch) {
            $this->logger->info("Sku => " . json_encode($sku_batch, true));
            foreach ($sku_batch as $sku) {
                if ($sku === null || trim((string)$sku) === "") {
                    continue;
                }
                try {
                    $this->processSku($sku, $property_id, $collection_value, $collection_slug_val);
                } catch (\Throwable $e) {
                    // one bad SKU must not stop the remaining batches
                    $this->logger->error(
                        'Cmcpro auto replace cron: SKU ' . $sku . ' failed: ' . $e->getMessage()
                    );
                }
            }
            // release products cached by the repository so memory stays flat across batches
            $this->_productRepository->cleanCache();
            $this->logger->info(
                'Cmcpro auto replace cron: batch ' . ($batch_index + 1) . '/' . $total_batches
                . ' done (' . count($sku_batch) . ' SKUs)'
            );
        }
        return true;
    }

    /**
     * Get every non-configurable SKU that has Cmcpro media and has not been auto-replaced yet.
     * Only the SKU column is fetched.
     *
     * @return array
     */
    private function getPendingSkus(): array
    {
        $product_collection = $this->collectionFactory->create();
        $product_collection
            ->addAttributeToFilter(
                [
                    ['attribute' => 'canto_multi_img', 'notnull' => true]
                ]
            )
            ->addAttributeToFilter(
                [
                    ['attribute' => 'canto_auto_replace', 'null' => true]
                ]
            )
            ->addAttributeToFilter('type_id', ['neq' => "configurable"]);

        return $this->fetchColumn($product_collection, 'e.sku', self::RUN_LIMIT);
    }

    /**
     * Clear canto_auto_replace on every enabled, visible product that has it set,
     * in chunks so large catalogues don't build one huge update.
     *
     * @return void
     */
    private function resetAutoReplaceAttribute()
    {
        $product_collection = $this->collectionFactory->create();
        $product_collection
            ->addAttributeToFilter('visibility', \Magento\Catalog\Model\Product\Visibility::VISIBILITY_BOTH)
            ->addAttributeToFilter('status', \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED)
            ->addAttributeToFilter(
                [
                    ['attribute' => 'canto_auto_replace', 'notnull' => true]
                ]
            );

        $ids = $this->fetchColumn($product_collection, 'e.entity_id');
        if (empty($ids)) {
            return;
        }

        $storeId = $this->storeManagerInterface->getStore()->getId();
        foreach (array_chunk($ids, self::RESET_CHUNK_SIZE) as $id_chunk) {
            $this->action->updateAttributes(
                $id_chunk,
                ['canto_auto_replace' => ""],
                $storeId
            );
        }
    }

    /**
     * Fetch a single column from a filtered product collection without loading products
     *
     * @param \Magento\Catalog\Model\ResourceModel\Product\Collection $product_collection
     * @param string $column
     * @param int|null $limit
     * @return array
     */
    private function fetchColumn($product_collection, $column, $limit = null): array
    {
        $select = clone $product_collection->getSelect();
        $select->reset(Select::COLUMNS)
            ->reset(Select::ORDER)
            ->reset(Select::LIMIT_COUNT)
            ->reset(Select::LIMIT_OFFSET)
            ->columns(['value' => $column])
            ->distinct(true)
            ->order('e.entity_id ASC');
        if ($limit !== null) {
            $select->limit($limit);
        }

        return $product_collection->getConnection()->fetchCol($select);
    }

    /**
     * Fetch Cmcpro data for one SKU and sync it, logging on failure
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
            $this->logFailure($sku, "Something problem in DAM side please contact to developer.");
            return;
        }

        $respon_array = json_decode($get_data, true);
        if (($respon_array['status'] ?? 0) != 1) {
            $this->logFailure($sku, $respon_array['message'] ?? 'Please Select The Metaproperty First.....');
            return;
        }

        $assets = $respon_array['data']['results'] ?? [];
        if (empty($assets)) {
            $this->logFailure($sku, 'No assets found in Cmcpro for this SKU.');
            return;
        }

        try {
            $this->getDataItem($assets, $collection_slug_val, $sku);
        } catch (Exception $e) {
            $this->logFailure($sku, $e->getMessage());
        }
    }

    /**
     * Write a failure row to the auto-replace log
     *
     * @param string $sku
     * @param mixed $message
     * @return void
     */
    private function logFailure($sku, $message)
    {
        $insert_data = [
            "sku" => $sku,
            "message" => $message,
            'media_id' => "",
            "data_type" => ""
        ];
        $this->getInsertDataTable($insert_data);
    }

    /**
     * Get Meta Properties Collection
     *
     * @param array $collection
     * @return array $response_array
     */
    public function getMetaPropertiesCollection($collection)
    {
        $this->logger->info("getMetaPropertiesCollection");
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
        $model = $this->_cantoAutoReplaceData->create();
        $data_image_data = [
            'sku' => $insert_data['sku'],
            'canto_data' =>$insert_data['message'],
            'media_id' => $insert_data['media_id'],
            'canto_data_type' => $insert_data['data_type']
        ];

        $model->setData($data_image_data);
        $model->save();
    }

    /**
     * Write one grouped log row per media type for a SKU, so the Replace Cron log
     * reads the same as the other grids ("N assets" in one row, not one per asset).
     *
     * @param string $sku
     * @param array $imageItems each has item_url
     * @param array $videoItems each has item_url
     * @return void
     */
    private function logGroupedAssets($sku, array $imageItems, array $videoItems)
    {
        if (!empty($imageItems)) {
            $this->getInsertDataTable([
                'sku' => $sku,
                'message' => implode(',', array_column($imageItems, 'item_url')),
                'media_id' => '',
                'data_type' => '1'
            ]);
        }
        if (!empty($videoItems)) {
            $this->getInsertDataTable([
                'sku' => $sku,
                'message' => implode(',', array_column($videoItems, 'item_url')),
                'media_id' => '',
                'data_type' => '3'
            ]);
        }
    }

    /**
     * Is Json
     *
     * @param string $sku
     * @param array $m_id
     * @param string $storeId
     * @param string $product_ids
     * @return $this
     */
    public function getInsertMedaiDataTable($sku, $m_id, $storeId, $product_ids)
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
     * Remove media table rows for the SKU whose media_id is not in the kept list.
     * Call once per SKU with the complete list of media ids that must survive;
     * an empty list is a no-op (nothing is known to survive, so nothing is removed).
     *
     * @param string $sku
     * @param array $keep_media_ids
     * @return void
     */
    public function getDeleteMedaiDataTable($sku, $keep_media_ids)
    {
        $keep_media_ids = array_values(array_filter(
            (array)$keep_media_ids,
            fn($m_id) => $m_id !== null && $m_id !== ''
        ));
        if (empty($keep_media_ids)) {
            return;
        }
        $model = $this->cantoMediaTableCollectionFactory->create();
        $model->addFieldToFilter('sku', ['eq' => [$sku]]);
        $model->addFieldToFilter('media_id', ['nin' => $keep_media_ids]);
        $model->load();
        foreach ($model as $mdata) {
            $this->cantoMediaTable->create()->load($mdata['id'])->delete();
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
        foreach ($assets as $asset) {
            $entry = $this->buildAssetItem($asset, $collection_data_slug_val, $current_sku);
            if ($entry === null) {
                continue;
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
        // CMP-769: honour the Canto "Sync to Product Record" flag — when mapped
        // (system_slug "sync_flag"), only assets marked "Yes" sync; No/unset are skipped.
        $sync_property = $collection_data_slug_val['sync_flag']['property_name'] ?? '';
        if ($sync_property !== '') {
            $sync_value = $additional[$sync_property] ?? '';
            if (is_array($sync_value)) {
                $sync_value = implode(' ', $sync_value);
            }
            if (strcasecmp(trim((string) $sync_value), 'Yes') !== 0) {
                return null;
            }
        }
        $role_property = $collection_data_slug_val['image_role']['property_name'] ?? '';
        $alt_property = $collection_data_slug_val['alt_text']['property_name'] ?? '';
        $asset_type_property = $collection_data_slug_val['asset_type']['property_name'] ?? '';
        $asset_type_value = $additional[$asset_type_property] ?? '';
        if (is_array($asset_type_value)) {
            $asset_type_value = implode(' ', $asset_type_value);
        }
        $asset_type_value = trim((string)$asset_type_value);

        $roles = array_values(array_filter((array)($additional[$role_property] ?? [])));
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
            $item['magento_image_role'] = $roles;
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
        // 3rd ?? part = asset type, for the CMP-769 document file name.
        $item['url'] = [
            $asset_url['directUrlOriginal'] . '??' . ($asset['name'] ?? '') . '??' . $asset_type_value . "\n"
        ];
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
        $this->logger->info("getProcessItem");

        $image_value_details_role = [];
        $temp_arr = [];
        $types = [];
        $image_alt_text = [];
        $byn_md_id_new = [];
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
                $types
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
     * @param string $canto_media_id
     * @param array $type
     */
    public function getUpdateImage(
        $img_json,
        $product_sku_key,
        $mg_img_role_option,
        $img_alt_text,
        $canto_media_id,
        $type
    ) {
        $this->logger->info("getUpdateImage");
        try {
            $storeId = $this->storeManagerInterface->getStore()->getId();
            $_product = $this->_productRepository->get($product_sku_key);
            $product_ids = $_product->getId();
            $image_value = $_product->getCantoMultiImg();
            $doc_values = $_product->getCantoDocument();
            $auto_replace = $_product->getCantoAutoReplace();
            $canto_media_ids = $canto_media_id[$product_sku_key];
            if ((in_array("image", $type) || in_array("video", $type))
                && !empty($image_value)
                && $auto_replace == null
            ) {
                $this->replaceImagesAndVideos(
                    $img_json,
                    $img_alt_text,
                    $mg_img_role_option,
                    $image_value,
                    $canto_media_ids,
                    $product_sku_key,
                    $product_ids,
                    $storeId
                );
            }
            if (in_array("document", $type) && !empty($doc_values)) {
                $this->replaceDocuments(
                    $img_json,
                    $doc_values,
                    $canto_media_ids,
                    $product_sku_key,
                    $product_ids,
                    $storeId
                );
            }
        } catch (Exception $e) {
            $this->logger->info("Sku => ". $product_sku_key ."error => ". $e->getMessage());
        }
    }

    /**
     * Rebuild canto_multi_img (images and videos) for a product that already has Cmcpro media
     *
     * @param string $img_json
     * @param string $img_alt_text
     * @param array $mg_img_role_option
     * @param string $image_value
     * @param array $canto_media_ids
     * @param string $product_sku_key
     * @param mixed $product_ids
     * @param mixed $storeId
     * @return void
     */
    private function replaceImagesAndVideos(
        $img_json,
        $img_alt_text,
        $mg_img_role_option,
        $image_value,
        $canto_media_ids,
        $product_sku_key,
        $product_ids,
        $storeId
    ) {
        $diff_image_detail = [];
        $new_image_detail = [];
        $diff_video_detail = [];
        $new_video_detail = [];
        $image = [];
        $video = [];
        $image_detail = [];
        $video_detail = [];

        $new_image_array = explode("\n", $img_json);
        $new_alttext_array = explode("\n", $img_alt_text);
        $new_magento_role_option_array = $mg_img_role_option;
        $all_item_url = [];
        $all_video_url = [];
        $item_old_value = json_decode($image_value, true);
        if (!is_array($item_old_value)) {
            $item_old_value = [];
        }
        if (count($item_old_value) > 0) {
            foreach ($item_old_value as $img) {
                if ($img['item_type'] == 'IMAGE') {
                    $all_item_url[] = $img['item_url'];
                } else {
                    $all_video_url[] = $img['item_url'];
                }
            }
        }
        $this->logger->info("all_item_url => ". json_encode($all_item_url));
        foreach ($new_image_array as $vv => $new_image_value) {
            if (trim($new_image_value) == "" || $new_image_value == "no image") {
                continue;
            }
            $item_url = explode("?", $new_image_value);
            $img_altText_val = $this->getAltTextValue($new_alttext_array, $vv);
            $curt_img_role = $this->getCurrentImageRole($new_magento_role_option_array, $vv);
            $find_video = strpos($new_image_value, "@@");
            $find_doc = strpos($new_image_value, "??");
            if (!$find_video && !$find_doc) {
                $this->logger->info("image_detail => ". $new_image_value);
                $image_detail[] = [
                    "item_url" => $new_image_value,
                    "alt_text" => $img_altText_val,
                    "image_role" => $curt_img_role,
                    "item_type" => 'IMAGE',
                    "thum_url" => $item_url[0],
                    "canto_md_id" => $canto_media_ids[$vv],
                    "is_import" => 0
                ];
                $image_detail = $this->stripRolesFromEarlierImages(
                    $image_detail,
                    $new_magento_role_option_array,
                    $vv
                );
                if (!in_array($item_url[0], $all_item_url)) {
                    $this->logger->info("diff_image_detail => ". $new_image_value);
                    $diff_image_detail[] = [
                        "item_url" => $new_image_value,
                        "alt_text" => $img_altText_val,
                        "image_role" => $curt_img_role,
                        "item_type" => 'IMAGE',
                        "thum_url" => $new_image_value,
                        "canto_md_id" => $canto_media_ids[$vv],
                        "is_import" => 0
                    ];
                    // Logging is grouped once per SKU after the loop (see below).
                    $item_old_value = $this->stripRolesFromAllImages(
                        $item_old_value,
                        $new_magento_role_option_array,
                        $vv
                    );
                    $diff_image_detail = $this->stripRolesFromEarlierImages(
                        $diff_image_detail,
                        $new_magento_role_option_array,
                        $vv
                    );
                }
            } elseif ($find_video) {
                $item_url = explode("@@", $new_image_value);
                $thum_url = explode("@@", $new_image_value);
                $this->logger->info("video_detail => ". $item_url[0]);
                $video_detail[] = [
                    "item_url" => $item_url[0],
                    "image_role" => null,
                    "item_type" => 'VIDEO',
                    "thum_url" => $thum_url[1],
                    "canto_md_id" => $canto_media_ids[$vv]
                ];
                if (!in_array($item_url[0], $all_video_url)) {
                    $this->logger->info("diff_video_detail => ". $item_url[0]);
                    $diff_video_detail[] = [
                        "item_url" => $item_url[0],
                        "image_role" => null,
                        "item_type" => 'VIDEO',
                        "thum_url" => $thum_url[1],
                        "canto_md_id" => $canto_media_ids[$vv]
                    ];
                }
            }
        }
        // Grouped log of the assets newly added this run (one row per type).
        $this->logGroupedAssets($product_sku_key, $diff_image_detail, $diff_video_detail);
        $image_detail = $this->applyDefaultBaseRoles($image_detail);
        $image_detail = $this->removePlaceholderRoles($image_detail);

        $d_img_roll = "";
        $d_media_id = [];
        if (count($diff_image_detail) > 0) {
            foreach ($diff_image_detail as $d_img) {
                $d_img_roll = $d_img['image_role'];
                $d_media_id[] =  $d_img['canto_md_id'];
            }
            $this->getInsertMedaiDataTable($product_sku_key, $d_media_id, $storeId, $product_ids);
        }
        $dv_media_id = [];
        if (count($diff_video_detail) > 0) {
            foreach ($diff_video_detail as $d_video) {
                $dv_media_id[] =  $d_video['canto_md_id'];
            }
            $this->getInsertMedaiDataTable($product_sku_key, $dv_media_id, $storeId, $product_ids);
        }
        $i_img_roll = "";
        $image_link = "";
        if (count($image_detail) > 0) {
            foreach ($image_detail as $img) {
                $image[] = $img['item_url'];
                if (!empty($img['image_role'])) {
                    $image_link = $img['item_url'];
                    $i_img_roll = $img['image_role'];
                }
            }
        }
        if (count($video_detail) > 0) {
            foreach ($video_detail as $video_row) {
                $video[] = $video_row['item_url'];
            }
        }
        foreach ($item_old_value as $key1 => $img) {
            if ($img['item_type'] == 'IMAGE') {
                if (in_array($img['item_url'], $image)) {
                    $item_key = array_search($img['item_url'], array_column($image_detail, "item_url"));
                    if (isset($d_img_roll)) {
                        $roll = $image_detail[$item_key]['image_role'];
                    } else {
                        $roll = $img['image_role'];
                    }
                    $new_image_detail[] = [
                        "item_url" => $img['item_url'],
                        "alt_text" => $image_detail[$item_key]['alt_text'],
                        "image_role" => $roll,
                        "item_type" => $img['item_type'],
                        "thum_url" => $img['thum_url'],
                        "canto_md_id" => $img['canto_md_id'],
                        "is_import" => $img['is_import']
                    ];
                }
                if (count($new_image_detail) > 1) {
                    $new_image_detail = $this->stripRolesFromEarlierImages(
                        $new_image_detail,
                        $new_magento_role_option_array,
                        $item_key
                    );
                }
            } elseif (count($video) > 0 && in_array($img['item_url'], $video)) {
                $new_video_detail[] = [
                    "item_url" => $img['item_url'],
                    "image_role" => null,
                    "item_type" => 'VIDEO',
                    "thum_url" => $img['thum_url'],
                    "canto_md_id" => $img['canto_md_id']
                ];
            }
        }
        $this->logger->info("diff_image_detail => ". json_encode($diff_image_detail));
        $this->logger->info("new_image_detail => ". json_encode($new_image_detail));
        $merge_img_video = array_merge($new_image_detail, $new_video_detail);
        $merge_diff_img_video = array_merge($diff_video_detail, $diff_image_detail);
        $array_merge = array_merge($image_detail, $video_detail);
        $this->logger->info("array_merge => ". json_encode($array_merge));
        $m_id = [];
        $types = [];
        foreach ($array_merge as $img) {
            $types[] = $img['item_type'];
            $m_id[] = $img['canto_md_id'];
        }
        // One cleanup per SKU keeping every media id that survives the merge,
        // then make sure every kept id is present in the media table
        $this->getDeleteMedaiDataTable($product_sku_key, $m_id);
        $this->getInsertMedaiDataTable($product_sku_key, $m_id, $storeId, $product_ids);
        $flag = $this->getMediaFlag($types);
        $new_value_array = json_encode($array_merge, true);
        $updated_values = [
            'canto_multi_img' => $new_value_array,
            'canto_isMain' => $flag,
            'canto_auto_replace' => 1,
            'use_canto_cdn' => 1
        ];
        $this->action->updateAttributes(
            [$product_ids],
            $updated_values,
            $storeId
        );
    }

    /**
     * Rebuild canto_document for a product that already has documents
     *
     * @param string $img_json
     * @param string $doc_values
     * @param array $canto_media_ids
     * @param string $product_sku_key
     * @param mixed $product_ids
     * @param mixed $storeId
     * @return void
     */
    private function replaceDocuments(
        $img_json,
        $doc_values,
        $canto_media_ids,
        $product_sku_key,
        $product_ids,
        $storeId
    ) {
        $this->readExistingDocuments($doc_values);
        $new_doc_array = explode("\n", $img_json);
        $doc_detail = [];
        foreach ($new_doc_array as $vv => $doc_line) {
            $find_doc = strpos($doc_line, "??");
            if (!$find_doc || empty($doc_line)) {
                continue;
            }
            $doc_parts = explode("??", $doc_line);
            if (!isset($doc_parts[1]) || !isset($canto_media_ids[$vv])) {
                continue;
            }
            // Download the PDF locally under the CMP-769 name and serve the local copy.
            $asset_type = isset($doc_parts[2]) ? trim($doc_parts[2]) : '';
            $doc_file_name = str_replace(
                ' ',
                '_',
                $canto_media_ids[$vv] . '_' . $product_sku_key . '_' . $asset_type . '_' . trim($doc_parts[1])
            );
            if (strtolower(substr($doc_file_name, -4)) !== '.pdf') {
                $doc_file_name .= '.pdf';
            }
            $doc_detail[] = [
                "item_url" => $this->assetCache->getLocalDocUrl(trim($doc_parts[0]), $doc_file_name),
                "item_type" => 'DOCUMENT',
                "doc_name" => $doc_parts[1],
                "canto_md_id" => $canto_media_ids[$vv]
            ];
        }
        if (!empty($doc_detail)) {
            $this->getInsertDataTable([
                'sku' => $product_sku_key,
                'message' => implode(',', array_column($doc_detail, 'item_url')),
                'media_id' => '',
                'data_type' => '2'
            ]);
        }
        $new_value_array = json_encode($doc_detail, true);
        $this->action->updateAttributes(
            [$product_ids],
            ['canto_document' => $new_value_array, 'canto_auto_replace' => 1],
            $storeId
        );
    }

    /**
     * Read existing document entries (kept from the original flow; values are not used further)
     *
     * @param string $doc_json
     * @return array
     */
    private function readExistingDocuments($doc_json)
    {
        $all_item_url = [];
        $b_id = [];
        $item_old_value = json_decode($doc_json, true);
        if (!is_array($item_old_value)) {
            return [$all_item_url, $b_id];
        }
        foreach ($item_old_value as $doc) {
            if ($doc['item_type'] == 'DOCUMENT') {
                $all_item_url[] = $doc['item_url'];
                $b_id[] = $doc['canto_md_id'];
            }
        }
        return [$all_item_url, $b_id];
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
     * Remove the roles at $roleKey from every IMAGE entry
     *
     * @param array $details
     * @param array $roleOptions
     * @param mixed $roleKey
     * @return array
     */
    private function stripRolesFromAllImages($details, $roleOptions, $roleKey)
    {
        if (count($details) > 0) {
            foreach ($details as $kv => $img) {
                if ($img['item_type'] != "IMAGE" || $roleOptions[$roleKey] == "###") {
                    continue;
                }
                $new_mg_role_array = (array)$roleOptions[$roleKey];
                if (count($img["image_role"]) > 0 && count($new_mg_role_array) > 0) {
                    $details[$kv]["image_role"] = array_diff($img["image_role"], $new_mg_role_array);
                }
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
     * @param array $types
     * @return int
     */
    private function getMediaFlag($types)
    {
        $flag = 0;
        if (in_array("IMAGE", $types) && in_array("VIDEO", $types)) {
            $flag = 1;
        } elseif (in_array("IMAGE", $types)) {
            $flag = 2;
        } elseif (in_array("VIDEO", $types)) {
            $flag = 3;
        }
        return $flag;
    }
}