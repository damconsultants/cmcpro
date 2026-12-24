<?php

namespace DamConsultants\Cmcpro\Cron;

use Psr\Log\LoggerInterface;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MetaPropertyCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoMediaTableCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MagentoSkuCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\MagentoSku;
use DamConsultants\Cmcpro\Model\InventoryGuard;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Exception;

class UpdateAllSku
{
    /**
     * Admin toggle for this cron
     */
    public const XML_PATH_ENABLE = 'cronimageconfig/update_all_canto/update_all_enable';

    /**
     * processSku() outcome: SKU handled, remove it from the queue
     */
    private const SKU_DONE = 'done';

    /**
     * processSku() outcome: skip to the next SKU without removing it
     */
    private const SKU_SKIP = 'skip';

    /**
     * Max SKUs processed per cron run.
     *
     * Each SKU triggers Canto API calls plus a full product load/save, so a large
     * batch in a single PHP process can exhaust memory (observed: MySQL OOM-killed on
     * a low-RAM host). Keep this conservative; remaining pending rows are picked up on
     * the next scheduled run.
     */
    private const BATCH_SIZE = 25;

    /**
     * Abort the batch early once process memory exceeds this fraction of the PHP
     * memory_limit, so an unusually heavy SKU cannot push the run into an OOM.
     */
    private const MEMORY_SAFETY_RATIO = 0.8;

    /**
     * @var \Magento\Framework\View\Result\PageFactory
     */
    protected $resultPageFactory = false;
    /**
     * @var $resultJsonFactory
     */
    protected $resultJsonFactory;
    /**
     * @var $productAction
     */
    protected $productAction;
    /**
     * @var $storeManagerInterface
     */
    protected $storeManagerInterface;
    /**
     * @var $metaPropertyCollectionFactory
     */
    protected $metaPropertyCollectionFactory;
    /**
     * @var $cantoMediaTable
     */
    protected $cantoMediaTable;
    /**
     * @var $cantoMediaTableCollectionFactory
     */
    protected $cantoMediaTableCollectionFactory;
    /**
     * @var $datahelper
     */
    protected $datahelper;
    /**
     * @var $_cantosycData
     */
    protected $_cantosycData;
    /**
     * @var $_productRepository
     */
    protected $_productRepository;
    /**
     * @var $product
     */
    protected $product;
    /**
     * @var ResourceConnection
     */
    protected $resource;
    /**
     * @var MagentoSkuCollectionFactory
     */
    protected $magentoSkuCollectionFactory;
    /**
     * @var MagentoSku
     */
    protected $magentoSku;

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var InventoryGuard
     */
    protected $inventoryGuard;

    /**
     * @var \DamConsultants\Cmcpro\Model\AssetCache
     */
    protected $assetCache;

    /**
     * Whether the Canto inventory for the SKU being processed is complete.
     * Defaults true so any flow that does not set it keeps the old behaviour;
     * processSku() sets it per SKU and the removal helpers honour it.
     *
     * @var bool
     */
    protected $inventoryComplete = true;

    /**
     * Product Sku.
     * @param \Magento\Catalog\Model\Product\Action $action
     * @param \Magento\Store\Model\StoreManagerInterface $storeManagerInterface
     * @param \DamConsultants\Cmcpro\Model\CantoConfigSyncDataFactory $cantosycData
     * @param \DamConsultants\Cmcpro\Model\CantoMediaTableFactory $cantoMediaTable
     * @param CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory
     * @param MagentoSkuCollectionFactory $magentoSkuCollectionFactory
     * @param MagentoSku $magentoSku
     * @param \Magento\Catalog\Model\Product $product
     * @param \Magento\Catalog\Model\ProductRepository $productRepository
     * @param MetaPropertyCollectionFactory $metaPropertyCollectionFactory
     * @param \DamConsultants\Cmcpro\Helper\Data $DataHelper
     * @param \Magento\Framework\Controller\Result\JsonFactory $jsonFactory
     * @param ResourceConnection $resource
     */
    public function __construct(
        \Magento\Catalog\Model\Product\Action $action,
        \Magento\Store\Model\StoreManagerInterface $storeManagerInterface,
        \DamConsultants\Cmcpro\Model\CantoConfigSyncDataFactory $cantosycData,
        \DamConsultants\Cmcpro\Model\CantoMediaTableFactory $cantoMediaTable,
        CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory,
        MagentoSkuCollectionFactory $magentoSkuCollectionFactory,
        MagentoSku $magentoSku,
        \Magento\Catalog\Model\Product $product,
        \Magento\Catalog\Model\ProductRepository $productRepository,
        MetaPropertyCollectionFactory $metaPropertyCollectionFactory,
        \DamConsultants\Cmcpro\Helper\Data $DataHelper,
        \Magento\Framework\Controller\Result\JsonFactory $jsonFactory,
        ResourceConnection $resource,
        ScopeConfigInterface $scopeConfig,
        InventoryGuard $inventoryGuard,
        \DamConsultants\Cmcpro\Model\AssetCache $assetCache
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->inventoryGuard = $inventoryGuard;
        $this->assetCache = $assetCache;
        $this->resultJsonFactory = $jsonFactory;
        $this->productAction = $action;
        $this->storeManagerInterface = $storeManagerInterface;
        $this->metaPropertyCollectionFactory = $metaPropertyCollectionFactory;
        $this->cantoMediaTable = $cantoMediaTable;
        $this->cantoMediaTableCollectionFactory = $cantoMediaTableCollectionFactory;
        $this->magentoSkuCollectionFactory = $magentoSkuCollectionFactory;
        $this->datahelper = $DataHelper;
        $this->magentoSku = $magentoSku;
        $this->_cantosycData = $cantosycData;
        $this->_productRepository = $productRepository;
        $this->product = $product;
        $this->resource = $resource;
    }

    /**
     * Execute
     *
     * @return boolean
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        if (!$this->scopeConfig->isSetFlag(self::XML_PATH_ENABLE)) {
            return $result->setData(['status' => 0, 'message' => 'Update all SKU cron is disabled.']);
        }
        $skucollection = $this->magentoSkuCollectionFactory->create();
        $skucollection->addFieldToFilter('status', 'pending')->setPageSize(self::BATCH_SIZE);
        if ($skucollection->getSize() === 0) {
            return $result->setData(['status' => 0, 'message' => 'No pending SKUs to process.']);
        }
        $property_id = null;

        $collection = $this->metaPropertyCollectionFactory->create()->getData();
        $meta_properties = $this->getMetaPropertiesCollection($collection);

        $collection_value = $meta_properties['collection_data_value'];
        $collection_slug_val = $meta_properties['collection_data_slug_val'];
        foreach ($skucollection as $skuData) {
            try {
                $outcome = $this->processSku(
                    $skuData,
                    $result,
                    $property_id,
                    $collection_value,
                    $collection_slug_val
                );
            } catch (\Throwable $e) {
                // One unexpected failure (DB deadlock, missing product, bad data) must
                // not abort the whole pending queue. Record the reason in the
                // Synchronization Log, drop the SKU from the queue, free any product
                // cached before the throw, and move on to the next SKU.
                $this->getInsertDataTable([
                    "sku" => $skuData['sku'] ?? '',
                    "message" => 'SKU sync failed: ' . $e->getMessage(),
                    "data_type" => "",
                    "lable" => 0
                ]);
                $this->markSkuFailed($skuData);
                $this->freeSkuMemory();
                continue;
            }
            // A failed SKU must not abort the queue: only remove rows that finished
            if ($outcome === self::SKU_DONE) {
                $this->magentoSku->delete($skuData);
            }
            // Release per-SKU memory: the product repository caches every loaded
            // product, which otherwise grows unbounded across the batch.
            $this->freeSkuMemory();
            // Stop early if we are close to the memory limit; the rest stays pending
            // and is handled on the next run instead of risking an OOM.
            if ($this->isMemoryNearLimit()) {
                break;
            }
        }
        $result_data = $result->setData([
            'status' => 1,
            'message' => 'Data Sync Successfully.Please check Cmcpro Synchronization Log.!'
        ]);
        return $result_data;
    }

    /**
     * Free memory accumulated while processing one SKU.
     *
     * ProductRepository keeps every loaded product in an in-process cache; without
     * clearing it the batch memory grows with each SKU. gc_collect_cycles() then
     * reclaims the detached objects.
     *
     * @return void
     */
    private function freeSkuMemory()
    {
        if (method_exists($this->_productRepository, 'cleanCache')) {
            $this->_productRepository->cleanCache();
        }
        gc_collect_cycles();
    }

    /**
     * Whether current memory usage is close to the configured PHP memory_limit.
     *
     * @return bool
     */
    private function isMemoryNearLimit()
    {
        $limit = $this->getMemoryLimitBytes();
        if ($limit <= 0) {
            // No limit (-1) or unparseable: cannot compare, so never force a break.
            return false;
        }
        return memory_get_usage(true) >= ($limit * self::MEMORY_SAFETY_RATIO);
    }

    /**
     * Resolve the PHP memory_limit into bytes (0 when unlimited/unknown).
     *
     * @return int
     */
    private function getMemoryLimitBytes()
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return 0;
        }
        $value = (int) $raw;
        switch (strtolower(substr($raw, -1))) {
            case 'g':
                $value *= 1024 * 1024 * 1024;
                break;
            case 'm':
                $value *= 1024 * 1024;
                break;
            case 'k':
                $value *= 1024;
                break;
        }
        return $value;
    }

    /**
     * Process a single queued SKU
     *
     * Returns SKU_DONE (delete row and continue), SKU_SKIP (continue without deleting)
     * or a JSON result that execute() must return immediately.
     *
     * @param mixed $skuData
     * @param \Magento\Framework\Controller\Result\Json $result
     * @param mixed $property_id
     * @param array $collection_value
     * @param array $collection_slug_val
     * @return string|\Magento\Framework\Controller\Result\Json
     */
    private function processSku($skuData, $result, $property_id, $collection_value, $collection_slug_val)
    {
        $sku = $skuData['sku'];
        if ($sku == "") {
            return self::SKU_DONE;
        }
        $select_attribute = $skuData['select_attribute'];
        $select_store = $skuData['select_store'];

        if (!$this->isSkuInCatalog($sku)) {
            $this->markSkuFailed($skuData);
            return self::SKU_SKIP;
        }

        $bd_sku = trim(preg_replace('/[^A-Za-z0-9-]/', '_', $sku));
        $storeIds = $this->storeManagerInterface->getStore()->getId();
        $_product = $this->_productRepository->get($sku);
        $product_ids = $_product->getId();
        $get_data = $this->datahelper->getImageSyncWithProperties(
            $bd_sku,
            $property_id,
            $collection_value
        );
        $getIsJson = $this->getIsJSON($get_data);
        if (empty($get_data) || !$getIsJson) {
            // A bad API response for one SKU must not abort the queue: log, mark failed, continue
            $insert_data = [
                "sku" => $sku,
                "message" => 'Something went wrong from API side, Please contact to support team!',
                "data_type" => "",
                "lable" => 0
            ];
            $this->getInsertDataTable($insert_data);
            $this->markSkuFailed($skuData);
            return self::SKU_SKIP;
        }

        $respon_array = json_decode($get_data, true);
        if (($respon_array['status'] ?? 0) != 1) {
            $insert_data = [
                "sku" => $sku,
                "message" => $respon_array['message'] ?? 'Please Select The Metaproperty First.....',
                "data_type" => "",
                "lable" => 0
            ];
            $this->getInsertDataTable($insert_data);
            $this->markSkuFailed($skuData);
            return self::SKU_SKIP;
        }

        // CMP-769 R3: only trust this response for removals when it is complete.
        // The removal helpers read this flag; an incomplete response never deletes.
        $this->inventoryComplete = $this->inventoryGuard->isComplete($respon_array);

        $assets = $respon_array['data']['results'] ?? [];
        if (!empty($assets)) {
            try {
                $this->getDataItem(
                    $storeIds,
                    $select_attribute,
                    $assets,
                    $collection_slug_val,
                    $sku
                );
            } catch (Exception $e) {
                $insert_data = [
                    "sku" => $sku,
                    "message" => $e->getMessage(),
                    "data_type" => "",
                    "lable" => 0
                ];
                $this->getInsertDataTable($insert_data);
            }
            return self::SKU_DONE;
        }

        // CMP-769 R3: an empty asset list only clears the product's Canto media when
        // the response is known to be complete. If it is not (API error/truncation),
        // leave the existing media untouched and retry on the next run.
        if (!$this->inventoryComplete) {
            $insert_data = [
                "sku" => $sku,
                "message" => 'Cmcpro inventory looked incomplete; kept existing media and will retry.',
                "data_type" => "",
                "lable" => "0"
            ];
            $this->getInsertDataTable($insert_data);
            return self::SKU_SKIP;
        }

        $this->resetCantoAttributes($product_ids, $storeIds, $select_store);
        $insert_data = [
            "sku" => $sku,
            "message" => 'No assets found in Cmcpro for this SKU.',
            "data_type" => "",
            "lable" => "0"
        ];
        $this->getInsertDataTable($insert_data);
        return self::SKU_DONE;
    }

    /**
     * Mark a queued SKU row as failed so it is excluded from the next 'pending' scan
     *
     * @param mixed $skuData
     * @return void
     */
    private function markSkuFailed($skuData)
    {
        // Remove the SKU from the queue instead of leaving a 'failed' row to pile up.
        // The failure reason is already written to the Synchronization Log
        // (getInsertDataTable) by the caller, so the pass/fail history is kept there;
        // the queue then only holds work still to do (no manual cleanup needed).
        try {
            $this->magentoSku->delete($skuData);
        } catch (Exception $e) {
            // If the row cannot be removed, fall back to flagging it so it is not retried.
            try {
                $skuData->setStatus('failed');
                $this->magentoSku->save($skuData);
            } catch (Exception $e2) {
                $this->getInsertDataTable([
                    "sku" => $skuData['sku'] ?? '',
                    "message" => 'Unable to clear failed SKU from queue: ' . $e2->getMessage(),
                    "data_type" => "",
                    "lable" => 0
                ]);
            }
        }
    }

    /**
     * Check the SKU exists in the catalog, logging when it does not
     *
     * @param string $sku
     * @return bool
     */
    private function isSkuInCatalog($sku)
    {
        try {
            $product_id = $this->product->getIdBySku($sku);
            if (!$product_id) {
                $insert_data = [
                    "sku" => $sku,
                    "message" => "SKU not found in products",
                    "data_type" => "",
                    "lable" => "0"
                ];
                $this->getInsertDataTable($insert_data);
                return false;
            }
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            $insert_data = [
                "sku" => $sku,
                "message" => "SKU not match in products",
                "data_type" => "",
                "lable" => "0"
            ];
            $this->getInsertDataTable($insert_data);
            return false;
        }
        return true;
    }

    /**
     * Clear Cmcpro attributes for the product in the selected store(s)
     *
     * @param mixed $product_ids
     * @param mixed $storeIds
     * @param mixed $select_store
     * @return void
     */
    private function resetCantoAttributes($product_ids, $storeIds, $select_store)
    {
        $updated_values = [
            'canto_multi_img' => null,
            'canto_isMain' => null,
            'canto_auto_replace' => null
        ];

        if ($select_store == 'all_store') {
            $this->productAction->updateAttributes(
                [$product_ids],
                $updated_values,
                $storeIds
            );
            $all_stores = $this->getMyStoreId();
            if (count($all_stores) > 0) {
                foreach ($all_stores as $storeId) {
                    $this->productAction->updateAttributes(
                        [$product_ids],
                        $updated_values,
                        $storeId
                    );
                }
            }
        } else {
            $this->productAction->updateAttributes(
                [$product_ids],
                $updated_values,
                $select_store
            );
        }
    }

    /**
     * All store-view IDs, used to clear Cmcpro attributes across every store.
     *
     * Returns an array (not a single id) so the count()/foreach in
     * resetCantoAttributes() work; a missing method here previously made the
     * "all_store" branch fatal (Call to undefined method getMyStoreId()).
     *
     * @return int[]
     */
    private function getMyStoreId()
    {
        $storeIds = [];
        foreach ($this->storeManagerInterface->getStores(true) as $store) {
            $storeIds[] = (int) $store->getId();
        }
        return $storeIds;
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
            'canto_sync_data' => $insert_data['message'],
            'canto_data_type' => $insert_data['data_type'],
            'sync_source' => 'cron',
            'lable' => $insert_data['lable']
        ];
        $model->setData($data_image_data);
        $model->save();
    }

    /**
     * Is Json
     *
     * @param string $sku
     * @param array $m_id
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
            $new_m_id = trim($new_data);
            $data_image_data = [
                'sku' => $sku,
                'media_id' => $new_m_id,
                'status' => "1",
            ];
            $model->setData($data_image_data);
            $model->save();
        }
        $updated_values = [
            'canto_delete_cron' => 1
        ];
        try {
            $this->productAction->updateAttributes(
                [$product_ids],
                $updated_values,
                $storeId
            );
        } catch (Exception $e) {
            $insert_data = [
                "sku" => $sku,
                "message" => $e->getMessage(),
                'media_id' => "",
                "data_type" => ""
            ];
            $this->getInsertDataTable($insert_data);
        }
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
        // CMP-769 R3: never prune against an incomplete inventory — a truncated
        // response would drop media ids from the keep list and delete good rows.
        if (!$this->inventoryComplete) {
            return;
        }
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
     * @param string $select_store
     * @param string $select_attribute
     * @param array $assets
     * @param array $collection_data_slug_val
     * @param array $current_sku
     * @return this
     */
    public function getDataItem(
        $select_store,
        $select_attribute,
        $assets,
        $collection_data_slug_val,
        $current_sku
    ) {
        $data_arr = [];
        $doc_data_arr = [];
        $data_val_arr = [];
        $doc_data = [];
        $result = $this->resultJsonFactory->create();
        foreach ($assets as $data_value) {
            $isTypeMatch = ($select_attribute == ($data_value['scheme'] ?? ''));
            if (!$isTypeMatch && $select_attribute != 'all_attribute') {
                continue;
            }
            $asset = $this->buildAssetItem($data_value, $collection_data_slug_val, $current_sku);
            if ($asset === null) {
                continue;
            }
            // Documents go to the separate document list only in the "all_attribute" branch
            if ($asset['is_doc'] && !$isTypeMatch) {
                $doc_data_arr[] = $current_sku;
                $doc_data[] = $asset['entry'];
            } else {
                $data_arr[] = $current_sku;
                $data_val_arr[] = $asset['entry'];
            }
        }
        if (count($data_arr) > 0) {
            $this->getProcessItem($data_arr, $data_val_arr, $select_attribute);
        }
        if (count($doc_data_arr) > 0) {
            $this->getProcessItemDoc($doc_data_arr, $doc_data, $select_attribute);
        }
        if (count($doc_data_arr) == 0 || count($data_arr) == 0) {
            $result_data = $result->setData(['status' => 0, 'message' => 'No Data Found...']);
            return $result_data;
        }
    }

    /**
     * Build a single asset entry (image, video or document) from the API data
     *
     * Returns null for a document without a URL.
     *
     * @param array $data_value
     * @param array $collection_data_slug_val
     * @param string $current_sku
     * @return array|null ['is_doc' => bool, 'entry' => array]
     */
    private function buildAssetItem($data_value, $collection_data_slug_val, $current_sku)
    {
        $asset_url = $data_value['url'] ?? [];
        $additional = $data_value['additional'] ?? [];
        // CMP-769: honour the Canto "Sync to Product Record" flag. When that property is
        // mapped (system_slug "sync_flag"), only assets explicitly marked "Yes" sync;
        // anything else (No / unset) is skipped so it stays in Canto but never reaches
        // the product record.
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
        $alt_text = $additional[$alt_property] ?? ($data_value['altText'] ?? '');
        if (is_array($alt_text)) {
            $alt_text = implode(' ', $alt_text);
        }
        $alt_text = trim((string)$alt_text);

        $entry = [
            "sku" => $current_sku,
            'magento_image_role' => [],
            'image_alt_text' => [($alt_text !== '' ? $alt_text : '###') . "\n"],
            'canto_media_id_new' => [$data_value['id']],
        ];

        if ($data_value['scheme'] == "image") {
            $entry['url'] = [($asset_url['directUrlPreview'] ?? "") . "\n"];
            $entry['magento_image_role'] = $roles;
            return ['is_doc' => false, 'entry' => $entry];
        }

        if ($data_value['scheme'] == "video") {
            $video_link = ($asset_url['directUrlPreviewPlay'] ?? "")
                . '@@' . ($asset_url['directUrlPreview'] ?? "");
            $entry['url'] = [$video_link . "\n"];
            $entry['type'] = "video";
            return ['is_doc' => false, 'entry' => $entry];
        }

        if (empty($asset_url['directUrlOriginal'])) {
            return null;
        }
        // Encode asset type as a 3rd @@ part so buildDocumentDetails can build the
        // CMP-769 file name {assetId}_{SKU}_{assetType}_{filename}.
        $entry['url'] = [
            $asset_url['directUrlOriginal'] . '@@' . ($data_value['name'] ?? '') . '@@' . $asset_type_value . "\n"
        ];
        return ['is_doc' => true, 'entry' => $entry];
    }

    /**
     * Get Process Item
     *
     * @param array $data_arr
     * @param array $data_val_arr
     * @param string $select_attribute
     * @return $this
     */
    public function getProcessItem($data_arr, $data_val_arr, $select_attribute)
    {
        $result = $this->resultJsonFactory->create();
        $image_value_details_role = [];
        $temp_arr = [];
        foreach ($data_arr as $key => $skus) {
            $temp_arr[$skus][] =  implode("", $data_val_arr[$key]["url"]);
            $image_value_details_role[$skus][] = $data_val_arr[$key]["magento_image_role"];
            $image_alt_text[$skus][] = implode("", $data_val_arr[$key]["image_alt_text"]);
            $byn_md_id_new[$skus][] = implode("", $data_val_arr[$key]["canto_media_id_new"]);
        }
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
                $select_attribute
            );
        }
    }

    /**
     * Get Process Item
     *
     * @param array $data_arr
     * @param array $data_val_arr
     * @param string $select_attribute
     * @return $this
     */
    public function getProcessItemDoc($data_arr, $data_val_arr, $select_attribute)
    {
        $result = $this->resultJsonFactory->create();
        $image_value_details_role = [];
        $temp_arr = [];
        foreach ($data_arr as $key => $skus) {
            $temp_arr[$skus][] =  implode("", $data_val_arr[$key]["url"]);
            $image_value_details_role[$skus][] = $data_val_arr[$key]["magento_image_role"];
            $image_alt_text[$skus][] = implode("", $data_val_arr[$key]["image_alt_text"]);
            $byn_md_id_new[$skus][] = implode("", $data_val_arr[$key]["canto_media_id_new"]);
        }
        foreach ($temp_arr as $product_sku_key => $image_value) {
            $img_json = implode("", $image_value);
            $mg_role = $image_value_details_role[$product_sku_key];
            $image_alt_text_value = implode("", $image_alt_text[$product_sku_key]);
            $this->getUpdateDoc(
                $img_json,
                $product_sku_key,
                $mg_role,
                $image_alt_text_value,
                $byn_md_id_new,
                $select_attribute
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
     * @param string $select_attribute
     */
    public function getUpdateDoc(
        $img_json,
        $product_sku_key,
        $mg_img_role_option,
        $img_alt_text,
        $canto_media_ids,
        $select_attribute
    ) {
        $result = $this->resultJsonFactory->create();
        try {
            $storeId = $this->storeManagerInterface->getStore()->getId();
            $_product = $this->_productRepository->get($product_sku_key);
            $product_ids = $_product->getId();
            $doc_values = $_product->getCantoDocument();
            $canto_media_id = $canto_media_ids[$product_sku_key];
            if (empty($doc_values)) {
                $doc_detail = $this->buildDocumentDetails(
                    $img_json,
                    $product_sku_key,
                    $canto_media_id,
                    false,
                    true
                );
            } else {
                $this->readExistingDocuments($doc_values);
                $doc_detail = $this->buildDocumentDetails(
                    $img_json,
                    $product_sku_key,
                    $canto_media_id,
                    true,
                    true
                );
            }
            $new_value_array = json_encode($doc_detail, true);
            $this->productAction->updateAttributes(
                [$product_ids],
                ['canto_document' => $new_value_array],
                $storeId
            );
        } catch (\Exception $e) {
            return $result->setData(['message' => $e->getMessage()]);
        }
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
     * Build document details from the "url@@name" lines
     *
     * @param string $img_json
     * @param string $product_sku_key
     * @param array $canto_media_id
     * @param bool $skipEmpty skip empty lines before parsing
     * @param bool $logEach write a sync log row for each document
     * @return array
     */
    private function buildDocumentDetails($img_json, $product_sku_key, $canto_media_id, $skipEmpty, $logEach)
    {
        $doc_detail = [];
        $new_doc_array = explode("\n", $img_json);
        foreach ($new_doc_array as $vv => $doc_line) {
            if ($skipEmpty && empty($doc_line)) {
                continue;
            }
            $doc_name = explode("@@", $doc_line);
            if (!isset($doc_name[1]) || !isset($canto_media_id[$vv])) {
                continue;
            }
            // Download the PDF to pub/media/attachment/attachment/ under the CMP-769
            // name {assetId}_{SKU}_{assetType}_{filename} and serve that local copy.
            $asset_type = isset($doc_name[2]) ? trim($doc_name[2]) : '';
            $doc_file_name = str_replace(
                ' ',
                '_',
                $canto_media_id[$vv] . '_' . $product_sku_key . '_' . $asset_type . '_' . trim($doc_name[1])
            );
            if (strtolower(substr($doc_file_name, -4)) !== '.pdf') {
                $doc_file_name .= '.pdf';
            }
            $doc_detail[] = [
                "item_url" => $this->assetCache->getLocalDocUrl(trim($doc_name[0]), $doc_file_name),
                "item_type" => 'DOCUMENT',
                "doc_name" => $doc_name[1],
                "canto_md_id" => $canto_media_id[$vv],
            ];
        }
        // Log once per SKU (grouped) so documents read like images ("N assets" in one row).
        if ($logEach && !empty($doc_detail)) {
            $this->getInsertDataTable([
                'sku' => $product_sku_key,
                'message' => implode(',', array_column($doc_detail, 'item_url')),
                'data_type' => '2',
                'lable' => 1
            ]);
        }
        return $doc_detail;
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
     * @param string $select_attribute
     */
    public function getUpdateImage(
        $img_json,
        $product_sku_key,
        $mg_img_role_option,
        $img_alt_text,
        $canto_media_ids,
        $select_attribute
    ) {
        $result = $this->resultJsonFactory->create();
        try {
            $storeId = $this->storeManagerInterface->getStore()->getId();
            $_product = $this->_productRepository->get($product_sku_key);
            $product_ids = $_product->getId();
            $image_value = $_product->getCantoMultiImg();
            $doc_value = $_product->getCantoDocument();
            $canto_media_id = $canto_media_ids[$product_sku_key];
            $args = [
                $img_json,
                $img_alt_text,
                $mg_img_role_option,
                $image_value,
                $canto_media_id,
                $product_sku_key,
                $product_ids,
                $storeId
            ];
            if ($select_attribute == "image") {
                if (!empty($image_value)) {
                    $this->updateImagesWithExisting(...$args);
                } else {
                    $this->updateImagesNew(...$args);
                }
            } elseif ($select_attribute == "video") {
                if (!empty($image_value)) {
                    $this->updateVideosWithExisting(
                        $img_json,
                        $image_value,
                        $canto_media_id,
                        $product_sku_key,
                        $product_ids,
                        $storeId
                    );
                } else {
                    $this->updateVideosNew($img_json, $canto_media_id, $product_sku_key, $product_ids, $storeId);
                }
            } elseif ($select_attribute == "document") {
                $this->updateDocumentAttribute(
                    $img_json,
                    $doc_value,
                    $canto_media_id,
                    $product_sku_key,
                    $product_ids,
                    $storeId
                );
            } elseif ($select_attribute == "all_attribute") {
                if (!empty($image_value)) {
                    $this->updateAllWithExisting(...$args);
                } else {
                    $this->updateAllNew(...$args);
                }
            }
        } catch (\Exception $e) {
            return $result->setData(['message' => $e->getMessage()]);
        }
    }

    /**
     * "image" attribute: product already has Cmcpro media
     *
     * @param string $img_json
     * @param string $img_alt_text
     * @param array $mg_img_role_option
     * @param string $image_value
     * @param array $canto_media_id
     * @param string $product_sku_key
     * @param mixed $product_ids
     * @param mixed $storeId
     * @return void
     */
    private function updateImagesWithExisting(
        $img_json,
        $img_alt_text,
        $mg_img_role_option,
        $image_value,
        $canto_media_id,
        $product_sku_key,
        $product_ids,
        $storeId
    ) {
        $image_detail = [];
        $diff_image_detail = [];
        $new_image_array = explode("\n", $img_json);
        $new_alttext_array = explode("\n", $img_alt_text);
        $new_magento_role_option_array = $mg_img_role_option;
        $all_item_url = [];
        $item_old_value = json_decode($image_value, true);
        if (!is_array($item_old_value)) {
            $item_old_value = [];
        }
        if (count($item_old_value) > 0) {
            foreach ($item_old_value as $img) {
                $all_item_url[] = $img['item_url'];
            }
        }
        foreach ($new_image_array as $vv => $new_image_value) {
            if (trim($new_image_value) == "" || $new_image_value == "no image") {
                continue;
            }
            $item_url = explode("@@", $new_image_value);
            $img_altText_val = $this->getAltTextValue($new_alttext_array, $vv);
            $curt_img_role = $this->getCurrentImageRole($new_magento_role_option_array, $vv);
            $find_video = strpos($new_image_value, "@@");
            if ($find_video) {
                continue;
            }
            $image_detail[] = [
                "item_url" => $new_image_value,
                "alt_text" => $img_altText_val,
                "image_role" => $curt_img_role,
                "item_type" => 'IMAGE',
                "thum_url" => $item_url[0],
                "canto_md_id" => $canto_media_id[$vv],
                "is_import" => 0,
            ];
            $image_detail = $this->stripRolesFromEarlierImages($image_detail, $new_magento_role_option_array, $vv);
            if (in_array($item_url[0], $all_item_url)) {
                continue;
            }
            $diff_image_detail[] = [
                "item_url" => $new_image_value,
                "alt_text" => $img_altText_val,
                "image_role" => $curt_img_role,
                "item_type" => 'IMAGE',
                "thum_url" => $new_image_value,
                "canto_md_id" => $canto_media_id[$vv],
                "is_import" => 0,
            ];
            $item_old_value = $this->stripRolesFromAllImages($item_old_value, $new_magento_role_option_array, $vv);
            $diff_image_detail = $this->stripRolesFromEarlierImages(
                $diff_image_detail,
                $new_magento_role_option_array,
                $vv
            );
        }
        $image_detail = $this->applyDefaultBaseRoles($image_detail);
        $image_detail = $this->removePlaceholderRoles($image_detail);

        $d_img_roll = "";
        $d_media_id = [];
        if (count($diff_image_detail) > 0) {
            foreach ($diff_image_detail as $d_img) {
                $d_img_roll = $d_img['image_role'];
                $d_media_id[] =  $d_img['canto_md_id'];
            }
            $this->getInsertMedaiDataTable($product_sku_key, $d_media_id, $product_ids, $storeId);
        }
        $image = [];
        if (count($image_detail) > 0) {
            foreach ($image_detail as $img) {
                $image[] = $img['item_url'];
            }
        }
        $old_video_detail = [];
        $new_image_detail = [];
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
                        "is_import" => $img['is_import'],
                    ];
                }
                if (count($new_image_detail) > 1) {
                    $new_image_detail = $this->stripRolesFromEarlierImages(
                        $new_image_detail,
                        $new_magento_role_option_array,
                        $item_key
                    );
                }
            } elseif ($img['item_type'] == 'VIDEO') {
                $old_video_detail[] = [
                    "item_url" => $img['item_url'],
                    "image_role" => null,
                    "item_type" => $img['item_type'],
                    "thum_url" => $img['thum_url'],
                    "canto_md_id" => $img['canto_md_id'],
                ];
            }
        }
        $array_merge = array_merge($new_image_detail, $diff_image_detail);
        $final_array_merge = array_merge($image_detail, $old_video_detail);
        $type = [];
        $image = [];
        $media_id = [];
        foreach ($final_array_merge as $img) {
            $type[] = $img['item_type'];
            $image[] = $img['item_url'];
            $media_id[] = $img['canto_md_id'];
        }
        // One cleanup per SKU keeping every media id that survives the merge
        $this->getDeleteMedaiDataTable($product_sku_key, $media_id);
        $this->getInsertMedaiDataTable($product_sku_key, $media_id, $product_ids, $storeId);
        $image_value_array = implode(',', $image);
        $flag = $this->getMediaFlag($type);
        $new_value_array = json_encode($final_array_merge, true);
        $data_image_data = [
            'sku' => $product_sku_key,
            'message' => $image_value_array,
            'data_type' => '1',
            "lable" => "1"
        ];
        $this->getInsertDataTable($data_image_data);
        $updated_values = [
            'canto_multi_img' => $new_value_array,
            'canto_isMain' => $flag,
            'use_canto_cdn' => 1
        ];
        $this->productAction->updateAttributes(
            [$product_ids],
            $updated_values,
            $storeId
        );
    }

    /**
     * "image" attribute: product has no Cmcpro media yet
     *
     * @param string $img_json
     * @param string $img_alt_text
     * @param array $mg_img_role_option
     * @param string $image_value
     * @param array $canto_media_id
     * @param string $product_sku_key
     * @param mixed $product_ids
     * @param mixed $storeId
     * @return void
     */
    private function updateImagesNew(
        $img_json,
        $img_alt_text,
        $mg_img_role_option,
        $image_value,
        $canto_media_id,
        $product_sku_key,
        $product_ids,
        $storeId
    ) {
        $image_detail = [];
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
            if (!$find_video) {
                $image_detail[] = [
                    "item_url" => $image_line,
                    "alt_text" => $img_altText_val,
                    "image_role" => $curt_img_role,
                    "item_type" => 'IMAGE',
                    "thum_url" => $image_line,
                    "canto_md_id" => $canto_media_id[$vv],
                    "is_import" => 0,
                ];
            }
            $image_detail = $this->stripRolesFromEarlierImages($image_detail, $new_magento_role_option_array, $vv);
        }
        $image_detail = $this->applyDefaultBaseRoles($image_detail);
        $media_id = [];
        $image = [];
        $type = [];
        foreach ($image_detail as $img) {
            $type[] = $img['item_type'];
            $image[] = $img['item_url'];
            $media_id[] = $img['canto_md_id'];
        }
        $this->getInsertMedaiDataTable($product_sku_key, $media_id, $product_ids, $storeId);
        $image_value_array = implode(',', $image);
        $flag = $this->getMediaFlag($type);
        $data_image_data = [
            'sku' => $product_sku_key,
            'message' => $image_value_array,
            'data_type' => '1',
            "lable" => "1"
        ];
        $this->getInsertDataTable($data_image_data);
        $new_value_array = json_encode($image_detail, true);

        $updated_values = [
            'canto_multi_img' => $new_value_array,
            'canto_isMain' => $flag,
            'use_canto_cdn' => 1
        ];
        $this->productAction->updateAttributes(
            [$product_ids],
            $updated_values,
            $storeId
        );
    }

    /**
     * "video" attribute: product already has Cmcpro media
     *
     * @param string $img_json
     * @param string $image_value
     * @param array $canto_media_id
     * @param string $product_sku_key
     * @param mixed $product_ids
     * @param mixed $storeId
     * @return void
     */
    private function updateVideosWithExisting(
        $img_json,
        $image_value,
        $canto_media_id,
        $product_sku_key,
        $product_ids,
        $storeId
    ) {
        $video_detail = [];
        $new_video_array = explode("\n", $img_json);
        $old_value_array = json_decode($image_value, true);
        if (!is_array($old_value_array)) {
            $old_value_array = [];
        }
        $old_item_url = [];
        if (!empty($old_value_array)) {
            foreach ($old_value_array as $value) {
                $old_item_url[] = $value['item_url'];
            }
        }
        foreach ($new_video_array as $vv => $video_value) {
            $item_url = explode("@@", $video_value);
            $thum_url = explode("@@", $video_value);
            $find_video = strpos($video_value, "@@");
            if ($find_video && !in_array($item_url[0], $old_item_url)) {
                $video_detail[] = [
                    "item_url" => $item_url[0],
                    "image_role" => null,
                    "item_type" => 'VIDEO',
                    "thum_url" => $thum_url[1],
                    "canto_md_id" => $canto_media_id[$vv],
                ];
            }
        }
        $array_merge = array_merge($old_value_array, $video_detail);
        $v_m_id = [];
        $type = [];
        foreach ($array_merge as $img) {
            $type[] = $img['item_type'];
            $v_m_id[] = $img['canto_md_id'];
        }
        // One cleanup per SKU keeping every media id that survives the merge
        $this->getDeleteMedaiDataTable($product_sku_key, $v_m_id);
        $this->getInsertMedaiDataTable($product_sku_key, $v_m_id, $product_ids, $storeId);
        $flag = $this->getMediaFlag($type);
        $new_value_array = json_encode($array_merge, true);
        $data_video_data = [
            'sku' => $product_sku_key,
            'message' => implode(',', array_column($array_merge, 'item_url')),
            'data_type' => '3',
            "lable" => "1"
        ];
        $this->getInsertDataTable($data_video_data);
        $updated_values = [
            'canto_multi_img' => $new_value_array,
            'canto_isMain' => $flag,
            'use_canto_cdn' => 1
        ];
        $this->productAction->updateAttributes(
            [$product_ids],
            $updated_values,
            $storeId
        );
    }

    /**
     * "video" attribute: product has no Cmcpro media yet
     *
     * @param string $img_json
     * @param array $canto_media_id
     * @param string $product_sku_key
     * @param mixed $product_ids
     * @param mixed $storeId
     * @return void
     */
    private function updateVideosNew($img_json, $canto_media_id, $product_sku_key, $product_ids, $storeId)
    {
        $new_video_array = explode("\n", $img_json);
        $video_detail = [];
        foreach ($new_video_array as $vv => $video_value) {
            $find_video = strpos($video_value, "@@");
            if ($find_video) {
                $item_url = explode("@@", $video_value);
                $thum_url = explode("@@", $video_value);
                $video_detail[] = [
                    "item_url" => $item_url[0],
                    "image_role" => null,
                    "item_type" => 'VIDEO',
                    "thum_url" => $thum_url[1],
                    "canto_md_id" => $canto_media_id[$vv],
                ];
            }
        }
        $video_m_id = [];
        $type = [];
        foreach ($video_detail as $img) {
            $type[] = $img['item_type'];
            $video_m_id[] = $img['canto_md_id'];
        }
        $this->getInsertMedaiDataTable($product_sku_key, $video_m_id, $product_ids, $storeId);
        $flag = $this->getMediaFlag($type);
        $new_value_array = json_encode($video_detail, true);
        $data_video_data = [
            'sku' => $product_sku_key,
            'message' => implode(',', array_column($video_detail, 'item_url')),
            'data_type' => '3',
            "lable" => "1"
        ];
        $this->getInsertDataTable($data_video_data);
        $updated_values = [
            'canto_multi_img' => $new_value_array,
            'canto_isMain' => $flag,
            'use_canto_cdn' => 1
        ];
        $this->productAction->updateAttributes(
            [$product_ids],
            $updated_values,
            $storeId
        );
    }

    /**
     * "document" attribute
     *
     * @param string $img_json
     * @param string $doc_value
     * @param array $canto_media_id
     * @param string $product_sku_key
     * @param mixed $product_ids
     * @param mixed $storeId
     * @return void
     */
    private function updateDocumentAttribute(
        $img_json,
        $doc_value,
        $canto_media_id,
        $product_sku_key,
        $product_ids,
        $storeId
    ) {
        if (empty($doc_value)) {
            // No sync log rows are written in this case (same as before)
            $doc_detail = $this->buildDocumentDetails($img_json, $product_sku_key, $canto_media_id, false, false);
        } else {
            $this->readExistingDocuments($doc_value);
            $doc_detail = $this->buildDocumentDetails($img_json, $product_sku_key, $canto_media_id, true, true);
        }
        $new_value_array = json_encode($doc_detail, true);
        $this->productAction->updateAttributes(
            [$product_ids],
            ['canto_document' => $new_value_array],
            $storeId
        );
    }

    /**
     * "all_attribute": product already has Cmcpro media
     *
     * @param string $img_json
     * @param string $img_alt_text
     * @param array $mg_img_role_option
     * @param string $image_value
     * @param array $canto_media_id
     * @param string $product_sku_key
     * @param mixed $product_ids
     * @param mixed $storeId
     * @return void
     */
    private function updateAllWithExisting(
        $img_json,
        $img_alt_text,
        $mg_img_role_option,
        $image_value,
        $canto_media_id,
        $product_sku_key,
        $product_ids,
        $storeId
    ) {
        $image_detail = [];
        $video_detail = [];
        $diff_image_detail = [];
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
        foreach ($new_image_array as $vv => $new_image_value) {
            if (trim($new_image_value) == "" || $new_image_value == "no image") {
                continue;
            }
            $item_url = explode("?", $new_image_value);
            $img_altText_val = $this->getAltTextValue($new_alttext_array, $vv);
            $curt_img_role = $this->getCurrentImageRole($new_magento_role_option_array, $vv);
            $find_video = strpos($new_image_value, "@@");
            if (!$find_video) {
                $image_detail[] = [
                    "item_url" => $new_image_value,
                    "alt_text" => $img_altText_val,
                    "image_role" => $curt_img_role,
                    "item_type" => 'IMAGE',
                    "thum_url" => $item_url[0],
                    "canto_md_id" => $canto_media_id[$vv],
                    "is_import" => 0,
                ];
                $image_detail = $this->stripRolesFromEarlierImages(
                    $image_detail,
                    $new_magento_role_option_array,
                    $vv
                );
                if (!in_array($item_url[0], $all_item_url)) {
                    $diff_image_detail[] = [
                        "item_url" => $new_image_value,
                        "alt_text" => $img_altText_val,
                        "image_role" => $curt_img_role,
                        "item_type" => 'IMAGE',
                        "thum_url" => $new_image_value,
                        "canto_md_id" => $canto_media_id[$vv],
                        "is_import" => 0,
                    ];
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
            } else {
                $item_url = explode("@@", $new_image_value);
                $video_detail_diff = [];
                // Reset for every video line (same as before)
                $video_detail = [];
                if (!empty($new_image_value)) {
                    $video_detail[] = [
                        "item_url" => $item_url[0],
                        "image_role" => null,
                        "item_type" => 'VIDEO',
                        "thum_url" => $item_url[1],
                        "canto_md_id" => $canto_media_id[$vv],
                    ];
                    if (!in_array($item_url[0], $all_video_url)) {
                        $video_detail_diff[] = [
                            "item_url" => $item_url[0],
                            "image_role" => null,
                            "item_type" => 'VIDEO',
                            "thum_url" => $item_url[1],
                            "canto_md_id" => $canto_media_id[$vv],
                        ];
                    }
                }
            }
        }
        $image_detail = $this->applyDefaultBaseRoles($image_detail);
        $image_detail = $this->removePlaceholderRoles($image_detail);
        $array_merge = array_merge($image_detail, $video_detail);
        $m_id = [];
        $type = [];
        foreach ($array_merge as $img) {
            $type[] = $img['item_type'];
            $m_id[] = $img['canto_md_id'];
        }
        // One cleanup per SKU keeping every media id that survives the merge
        $this->getDeleteMedaiDataTable($product_sku_key, $m_id);
        $this->getInsertMedaiDataTable($product_sku_key, $m_id, $product_ids, $storeId);

        $flag = $this->getMediaFlag($type);
        $new_value_array = json_encode($array_merge, true);
        $this->logSyncedAssets($product_sku_key, $array_merge);
        $updated_values = [
            'canto_multi_img' => $new_value_array,
            'canto_isMain' => $flag,
            'use_canto_cdn' => 1
        ];
        $this->productAction->updateAttributes(
            [$product_ids],
            $updated_values,
            $storeId
        );
    }

    /**
     * "all_attribute": product has no Cmcpro media yet
     *
     * @param string $img_json
     * @param string $img_alt_text
     * @param array $mg_img_role_option
     * @param string $image_value
     * @param array $canto_media_id
     * @param string $product_sku_key
     * @param mixed $product_ids
     * @param mixed $storeId
     * @return void
     */
    private function updateAllNew(
        $img_json,
        $img_alt_text,
        $mg_img_role_option,
        $image_value,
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
            if (!$find_video) {
                $image_detail[] = [
                    "item_url" => $image_line,
                    "alt_text" => $img_altText_val,
                    "image_role" => $curt_img_role,
                    "item_type" => 'IMAGE',
                    "thum_url" => $image_line,
                    "canto_md_id" => $canto_media_id[$vv],
                    "is_import" => 0,
                ];
                // Logging is done once per SKU after the loop (grouped), so the
                // sync log matches the manual sync ("N assets" in one row).
                $image_detail = $this->stripRolesFromEarlierImages(
                    $image_detail,
                    $new_magento_role_option_array,
                    $vv
                );
            } elseif (!empty($image_line)) {
                $item_url = explode("@@", $image_line);
                $video_detail[] = [
                    "item_url" => $item_url[0],
                    "image_role" => null,
                    "item_type" => 'VIDEO',
                    "thum_url" => $item_url[1],
                    "canto_md_id" => $canto_media_id[$vv],
                ];
            }
        }
        $image_detail = $this->applyDefaultBaseRoles($image_detail);
        $image_detail = $this->removePlaceholderRoles($image_detail);
        $media_id = [];
        $image = [];
        $type = [];
        $both_merge = array_merge($image_detail, $video_detail);
        foreach ($both_merge as $img) {
            $type[] = $img['item_type'];
            $image[] = $img['item_url'];
            $media_id[] = $img['canto_md_id'];
        }
        $this->getInsertMedaiDataTable($product_sku_key, $media_id, $product_ids, $storeId);
        $flag = $this->getMediaFlag($type);
        $new_value_array = json_encode($both_merge, true);
        $this->logSyncedAssets($product_sku_key, $both_merge);

        $updated_values = [
            'canto_multi_img' => $new_value_array,
            'canto_isMain' => $flag,
            'use_canto_cdn' => 1
        ];
        $this->productAction->updateAttributes(
            [$product_ids],
            $updated_values,
            $storeId
        );
    }

    /**
     * Write one grouped Synchronization-Log row per media type for a SKU, so the log
     * reads the same whether the sync ran from the cron or a manual run ("N assets"
     * in one row instead of one row per asset).
     *
     * @param string $sku
     * @param array $mergedItems each has item_type + item_url
     * @return void
     */
    private function logSyncedAssets($sku, array $mergedItems)
    {
        $imageUrls = [];
        $videoUrls = [];
        foreach ($mergedItems as $item) {
            if (($item['item_type'] ?? '') === 'VIDEO') {
                $videoUrls[] = $item['item_url'] ?? '';
            } else {
                $imageUrls[] = $item['item_url'] ?? '';
            }
        }
        if (!empty($imageUrls)) {
            $this->getInsertDataTable([
                'sku' => $sku,
                'message' => implode(',', $imageUrls),
                'data_type' => '1',
                'lable' => 1
            ]);
        }
        if (!empty($videoUrls)) {
            $this->getInsertDataTable([
                'sku' => $sku,
                'message' => implode(',', $videoUrls),
                'data_type' => '3',
                'lable' => 1
            ]);
        }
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
}