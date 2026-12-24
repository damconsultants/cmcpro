<?php

namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MetaPropertyCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoMediaTableCollectionFactory;

class Psku extends \Magento\Backend\App\Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::import';

    /**
     * @var \Magento\Framework\View\Result\PageFactory
     */
    protected $resultPageFactory = false;
    /**
     * @var cantoMediaTable
     */
    protected $cantoMediaTable;
    /**
     * @var cantoMediaTableCollectionFactory
     */
    protected $cantoMediaTableCollectionFactory;
    /**
     * @var _productRepository
     */
    protected $_productRepository;
    /**
     * @var datahelper
     */
    protected $datahelper;
    /**
     * @var productAction
     */
    protected $productAction;
    /**
     * @var _cantosycData
     */
    protected $_cantosycData;
    /**
     * @var \DamConsultants\Cmcpro\Model\AssetCache
     */
    protected $assetCache;
    /**
     * @var metaPropertyCollectionFactory
     */
    protected $metaPropertyCollectionFactory;
    /**
     * @var storeManagerInterface
     */
    protected $storeManagerInterface;
    /**
     * @var resultJsonFactory
     */
    protected $resultJsonFactory;
    /**
     * @var product
     */
    protected $product;

    /**
     * Product Sku.
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Magento\Catalog\Model\Product\Action $action
     * @param \Magento\Store\Model\StoreManagerInterface $storeManagerInterface
     * @param \DamConsultants\Cmcpro\Model\CantoConfigSyncDataFactory $cantosycData
     * @param \DamConsultants\Cmcpro\Model\CantoMediaTableFactory $cantoMediaTable
     * @param CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory
     * @param \Magento\Catalog\Model\Product $product
     * @param \Magento\Catalog\Model\ProductRepository $productRepository
     * @param MetaPropertyCollectionFactory $metaPropertyCollectionFactory
     * @param \DamConsultants\Cmcpro\Helper\Data $DataHelper
     * @param \Magento\Framework\Controller\Result\JsonFactory $jsonFactory
     * @param \Magento\Framework\App\ResourceConnection $resource
     */
    public function __construct(
        \Magento\Backend\App\Action\Context $context,
        \Magento\Catalog\Model\Product\Action $action,
        \Magento\Store\Model\StoreManagerInterface $storeManagerInterface,
        \DamConsultants\Cmcpro\Model\CantoConfigSyncDataFactory $cantosycData,
        \DamConsultants\Cmcpro\Model\CantoMediaTableFactory $cantoMediaTable,
        CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory,
        \Magento\Catalog\Model\Product $product,
        \Magento\Catalog\Model\ProductRepository $productRepository,
        MetaPropertyCollectionFactory $metaPropertyCollectionFactory,
        \DamConsultants\Cmcpro\Helper\Data $DataHelper,
        \Magento\Framework\Controller\Result\JsonFactory $jsonFactory,
        \Magento\Framework\App\ResourceConnection $resource,
        \DamConsultants\Cmcpro\Model\AssetCache $assetCache
    ) {
        parent::__construct($context);
        $this->resultJsonFactory = $jsonFactory;
        $this->productAction = $action;
        $this->storeManagerInterface = $storeManagerInterface;
        $this->metaPropertyCollectionFactory = $metaPropertyCollectionFactory;
        $this->datahelper = $DataHelper;
        $this->cantoMediaTable = $cantoMediaTable;
        $this->cantoMediaTableCollectionFactory = $cantoMediaTableCollectionFactory;
        $this->_cantosycData = $cantosycData;
        $this->_productRepository = $productRepository;
        $this->product = $product;
        $this->assetCache = $assetCache;
    }
    /**
     * Execute
     *
     * @return $this
     */
    public function execute()
    {
        if (!$this->getRequest()->isAjax()) {
            $this->_forward('noroute');
            return '';
        }

        $product_sku = trim((string)$this->getRequest()->getParam('product_sku'));
        $select_attribute = $this->getRequest()->getParam('select_attribute');
        $result = $this->resultJsonFactory->create();

        if (empty($product_sku)) {
            return $result->setData(['status' => 0, 'message' => 'Please enter at least one SKU.']);
        }

        // Load meta properties
        $meta_properties = $this->getMetaPropertiesCollection(
            $this->metaPropertyCollectionFactory->create()->getData()
        );
        $collection_value = $meta_properties['collection_data_value'];
        $collection_slug_val = $meta_properties['collection_data_slug_val'];

        foreach (explode(',', $product_sku) as $sku) {
            $sku = trim($sku);
            if ($sku === '') {
                continue;
            }
            try {
                $product_id = $this->product->getIdBySku($sku);
                if (!$product_id) {
                    $this->insertLog($sku, "SKU not found in products");
                    continue;
                }
            } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
                $this->insertLog($sku, "SKU not match in products");
                continue;
            }
            $bd_sku = trim(preg_replace('/[^A-Za-z0-9-]/', '_', $sku));
            $get_data = $this->datahelper->getImageSyncWithProperties($bd_sku, null, $collection_value);

            if (empty($get_data) || !$this->getIsJSON($get_data)) {
                return $result->setData([
                    'status' => 0,
                    'message' => 'Something went wrong from API side, please contact support team!'
                ]);
            }

            $response = json_decode($get_data, true);
            if (($response['status'] ?? 0) != 1) {
                $this->insertLog($sku, $response['message'] ?? 'Please Select The Metaproperty First.....');
                return $result->setData([
                    'status' => 0,
                    'message' => 'Please check Cmcpro Synchronization. Action Log.....'
                ]);
            }

            $assets = $response['data']['results'] ?? [];
            if (!empty($assets)) {
                try {
                    $this->getDataItem($select_attribute, $assets, $collection_slug_val, $sku);
                } catch (\Exception $e) {
                    $this->insertLog($sku, $e->getMessage());
                }
            } else {
                $this->insertLog($sku, 'No assets found in Cmcpro for this SKU.');
                $this->resetProductAttributes($sku);
            }
        }

        return $result->setData([
            'status' => 1,
            'message' => 'Data Sync Successfully. Please check Cmcpro Synchronization Log.!'
        ]);
    }

    /**
     * Insert log data
     *
     * @param string $sku
     * @param string $message
     * @return void
     */
    private function insertLog(string $sku, string $message): void
    {
        $this->getInsertDataTable([
            'sku' => $sku,
            'message' => $message,
            'data_type' => '',
            'lable' => '0'
        ]);
    }

    /**
     * Reset product attributes when sync fails
     *
     * @param string $sku
     * @return void
     */
    private function resetProductAttributes(string $sku): void
    {
        $product_id = $this->product->getIdBySku($sku);
        if (!$product_id) {
            return;
        }

        $updated_values = [
            'canto_multi_img' => null,
            'canto_isMain' => null
        ];
        $storeId = $this->storeManagerInterface->getStore()->getId();
        $this->productAction->updateAttributes([$product_id], $updated_values, $storeId);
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
                    'canto_property_slug' => $collection_value['canto_property_slug'],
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
            'sync_source' => 'manual',
            'lable' => $insert_data['lable']
        ];
        $model->setData($data_image_data);
        $model->save();
    }

    /**
     * Download a Canto document under the CMP-769 name and return its local media URL.
     *
     * @param string $remoteUrl
     * @param string $sourceName
     * @param string $assetType
     * @param string $sku
     * @param string $assetId
     * @return string
     */
    private function localDocUrl($remoteUrl, $sourceName, $assetType, $sku, $assetId)
    {
        $fileName = str_replace(
            ' ',
            '_',
            $assetId . '_' . $sku . '_' . trim((string)$assetType) . '_' . trim((string)$sourceName)
        );
        if (strtolower(substr($fileName, -4)) !== '.pdf') {
            $fileName .= '.pdf';
        }
        return $this->assetCache->getLocalDocUrl(trim((string)$remoteUrl), $fileName);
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
        $this->productAction->updateAttributes(
            [$product_ids],
            $updated_values,
            $storeId
        );
    }
    /**
     * Is Json
     *
     * @param string $sku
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
     * Delete specific media-id tracking rows for a sku (used when an asset was
     * removed in Cmcpro so it no longer lingers in the mapping table on re-sync).
     *
     * @param string $sku
     * @param array $mediaIds
     * @return void
     */
    private function removeMediaDataRows($sku, array $mediaIds)
    {
        $mediaIds = array_values(array_filter(array_map('trim', $mediaIds)));
        if (empty($mediaIds)) {
            return;
        }
        $collection = $this->cantoMediaTableCollectionFactory->create()
            ->addFieldToFilter('sku', ['eq' => $sku])
            ->addFieldToFilter('media_id', ['in' => $mediaIds]);
        foreach ($collection as $row) {
            $this->cantoMediaTable->create()->load($row['id'])->delete();
        }
    }

    /**
     * Get Data Item
     *
     * @param string $select_attribute
     * @param array $assets
     * @param array $collection_data_slug_val
     * @param string $current_sku
     */
    public function getDataItem($select_attribute, $assets, $collection_data_slug_val, $current_sku)
    {
        $data_arr = [];
        $data_val_arr = [];
        $doc_data_arr = [];
        $doc_val_arr = [];
        $result = $this->resultJsonFactory->create();
        $role_property = $collection_data_slug_val['image_role']['property_name'] ?? '';
        $alt_property = $collection_data_slug_val['alt_text']['property_name'] ?? '';
        $asset_type_property = $collection_data_slug_val['asset_type']['property_name'] ?? '';

        // CMP-769: honour the Canto "Sync to Product Record" flag. When that property is
        // mapped (system_slug "sync_flag"), keep only assets explicitly marked "Yes";
        // No/unset assets are dropped up front so they are excluded from both the sync and
        // the all_current_ids prune list (otherwise a previously-synced one would linger).
        $sync_property = $collection_data_slug_val['sync_flag']['property_name'] ?? '';
        if ($sync_property !== '') {
            $assets = array_values(array_filter($assets, function ($a) use ($sync_property) {
                $v = $a['additional'][$sync_property] ?? '';
                if (is_array($v)) {
                    $v = implode(' ', $v);
                }
                return strcasecmp(trim((string) $v), 'Yes') === 0;
            }));
        }

        // Every Cmcpro media id this SKU currently has (all types). Used on re-sync
        // to drop items that were deleted in Cmcpro (e.g. a removed video) instead
        // of keeping them forever. The vendor API returns all asset types, so an
        // "image" sync still knows which videos still exist.
        $all_current_ids = [];
        foreach ($assets as $a) {
            if (!empty($a['id'])) {
                $all_current_ids[] = trim((string)$a['id']);
            }
        }

        foreach ($assets as $asset) {
            $asset_type = $asset['scheme'] ?? '';
            if ($select_attribute != $asset_type && $select_attribute != 'all_attribute') {
                continue;
            }
            $asset_url = $asset['url'] ?? [];
            $additional = $asset['additional'] ?? [];

            $roles = $additional[$role_property] ?? [];
            $roles = array_values(array_filter((array)$roles));

            $alt_text = $additional[$alt_property] ?? ($asset['altText'] ?? '');
            if (is_array($alt_text)) {
                $alt_text = implode(' ', $alt_text);
            }
            $alt_text = trim((string)$alt_text);

            if ($asset_type == "image") {
                $url = [($asset_url['directUrlPreview'] ?? "") . "\n"];
                $type = "image";
            } elseif ($asset_type == "video") {
                $video_link = ($asset_url['directUrlPreviewPlay'] ?? "")
                    . '@@' . ($asset_url['directUrlPreview'] ?? "");
                $url = [$video_link . "\n"];
                $type = "video";
            } else {
                $asset_type_value = $additional[$asset_type_property] ?? '';
                if (is_array($asset_type_value)) {
                    $asset_type_value = implode(' ', $asset_type_value);
                }
                // 3rd @@ part = asset type, for the CMP-769 document file name.
                $url = [($asset_url['directUrlOriginal'] ?? "") . '@@' . ($asset['name'] ?? "")
                    . '@@' . trim((string)$asset_type_value) . "\n"];
                $type = "doc";
            }

            $data_p = [
                "sku" => $current_sku,
                "url" => $url,
                "magento_image_role" => $roles,
                "image_alt_text" => [($alt_text !== '' ? $alt_text : '###') . "\n"],
                "canto_media_id_new" => [$asset['id']]
            ];
            if ($type !== "image") {
                $data_p["type"] = $type;
            }
            if ($type == "doc" && $select_attribute == 'all_attribute') {
                $doc_data_arr[] = $current_sku;
                $doc_val_arr[] = $data_p;
            } else {
                $data_arr[] = $current_sku;
                $data_val_arr[] = $data_p;
            }
        }

        if (count($data_arr) > 0) {
            $this->getProcessItem($data_arr, $data_val_arr, $all_current_ids);
        }
        if (count($doc_data_arr) > 0) {
            $this->getProcessItemDoc($doc_data_arr, $doc_val_arr);
        }
        if (count($data_arr) == 0 && count($doc_data_arr) == 0) {
            return $result->setData(['status' => 0, 'message' => 'No Data Found...']);
        }
    }
    /**
     * Get Process Item
     *
     * @param array $data_arr
     * @param array $data_val_arr
     * @return $this
     */
    public function getProcessItem($data_arr, $data_val_arr, $all_current_ids = [])
    {
        $result = $this->resultJsonFactory->create();
        $image_value_details_role = [];
        $image_alt_text = [];
        $byn_md_id_new = [];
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
                $all_current_ids
            );
        }
    }

    /**
     * Get Process Item
     *
     * @param array $data_arr
     * @param array $data_val_arr
     * @return $this
     */
    public function getProcessItemDoc($data_arr, $data_val_arr)
    {
        $result = $this->resultJsonFactory->create();
        $image_value_details_role = [];
        $image_alt_text = [];
        $byn_md_id_new = [];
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
                $byn_md_id_new
            );
        }
    }

    /**
     * Upate Item
     *
     * @param string $img_json
     * @param string $product_sku_key
     * @param string $mg_img_role_option
     * @param string $img_alt_text
     * @param string $canto_media_ids
     * @return $this
     */
    public function getUpdateDoc($img_json, $product_sku_key, $mg_img_role_option, $img_alt_text, $canto_media_ids)
    {
        $result = $this->resultJsonFactory->create();
        $select_attribute = $this->getRequest()->getParam('select_attribute');
        $image_detail = [];
        $video_detail = [];
        $diff_image_detail = [];
        try {
            $storeId = $this->storeManagerInterface->getStore()->getId();
            $_product = $this->_productRepository->get($product_sku_key);
            $product_ids = $_product->getId();
            $image_value = $_product->getCantoMultiImg();
            $doc_values = $_product->getCantoDocument();
            $canto_media_id = $canto_media_ids[$product_sku_key];
            if (empty($doc_values)) {
                $new_doc_array = explode("\n", $img_json);
                $doc_detail = [];
                foreach ($new_doc_array as $vv => $doc_value) {
                    if (empty($doc_value)) {
                        continue;
                    }
                    $doc_name = explode("@@", $doc_value);
                    $media_doc_explode = explode("/", $doc_name[0]);
                    $doc_detail[] = [
                        "item_url" => $this->localDocUrl($doc_name[0], $doc_name[1], $doc_name[2] ?? '', $product_sku_key, $canto_media_id[$vv]),
                        "item_type" => 'DOCUMENT',
                        "doc_name" => $doc_name[1],
                        "canto_md_id" => $canto_media_id[$vv]
                    ];
                }
                // Log once per SKU (grouped) so documents read like images ("N assets").
                if (!empty($doc_detail)) {
                    $this->getInsertDataTable([
                        'sku' => $product_sku_key,
                        'message' => implode(',', array_column($doc_detail, 'item_url')),
                        'data_type' => '2',
                        'lable' => 1
                    ]);
                }
                $new_value_array = json_encode($doc_detail, true);

                $this->productAction->updateAttributes(
                    [$product_ids],
                    ['canto_document' => $new_value_array],
                    $storeId
                );
            } else {
                $item_old_value = json_decode($doc_values, true);
                $b_id = [];
                if (is_array($item_old_value) && count($item_old_value) > 0) {
                    foreach ($item_old_value as $doc) {
                        if ($doc['item_type'] == 'DOCUMENT') {
                            $all_item_url[] = $doc['item_url'];
                            $b_id[] = $doc['canto_md_id'];
                        }
                    }
                }
                $new_doc_array = explode("\n", $img_json);
                $doc_detail = [];
                foreach ($new_doc_array as $vv => $doc_value) {
                    if (!empty($doc_value)) {
                        $item_url = explode("?", $doc_value);
                        $doc_name = explode("@@", $doc_value);
                        $media_doc_explode = explode("/", $item_url[0]);
                        if (!in_array($canto_media_id[$vv], $b_id)) {
                            $doc_detail[] = [
                                "item_url" => $this->localDocUrl($doc_name[0], $doc_name[1], $doc_name[2] ?? '', $product_sku_key, $canto_media_id[$vv]),
                                "item_type" => 'DOCUMENT',
                                "doc_name" => $doc_name[1],
                                "canto_md_id" => $canto_media_id[$vv],
                            ];
                        }
                    }
                }
                // Log once per SKU (grouped) so documents read like images ("N assets").
                $array_merg = array_merge($item_old_value, $doc_detail);
                // Log the full current document set every sync (like images), so a
                // re-sync still shows the documents even when nothing new was added.
                if (!empty($array_merg)) {
                    $this->getInsertDataTable([
                        'sku' => $product_sku_key,
                        'message' => implode(',', array_column($array_merg, 'item_url')),
                        'data_type' => '2',
                        'lable' => 1
                    ]);
                }
                $new_value_array = json_encode($array_merg, true);
                $this->productAction->updateAttributes(
                    [$product_ids],
                    ['canto_document' => $new_value_array],
                    $storeId
                );
            }
        } catch (\Exception $e) {
            return $result->setData(['message' => $e->getMessage()]);
        }
    }

    // phpcs:disable Generic.Metrics.NestingLevel
    /**
     * Upate Item
     *
     * @param string $img_json
     * @param string $product_sku_key
     * @param string $mg_img_role_option
     * @param string $img_alt_text
     * @param string $canto_media_ids
     * @return $this
     */
    public function getUpdateImage(
        $img_json,
        $product_sku_key,
        $mg_img_role_option,
        $img_alt_text,
        $canto_media_ids,
        $all_current_ids = []
    ) {
        $result = $this->resultJsonFactory->create();
        $select_attribute = $this->getRequest()->getParam('select_attribute');
        $image_detail = [];
        $video_detail = [];
        $diff_image_detail = [];
        $removed_video_media_ids = [];
        try {
            $storeId = $this->storeManagerInterface->getStore()->getId();
            $_product = $this->_productRepository->get($product_sku_key);
            $product_ids = $_product->getId();
            $image_value = $_product->getCantoMultiImg();
            $doc_value = $_product->getCantoDocument();
            $canto_media_id = $canto_media_ids[$product_sku_key];
            $requestPlpOverImg = $this->getRequest()->getParam('plp_over_img_value');
            $requestPdpImg = $this->getRequest()->getParam('pdp_img_value');
            $plp_over_img = is_array($requestPlpOverImg)
                ? $requestPlpOverImg
                : explode("\n", (string)$requestPlpOverImg);
            $pdp_img = is_array($requestPdpImg)
                ? $requestPdpImg
                : explode("\n", (string)$requestPdpImg);
            if ($select_attribute == "image") {
                if (!empty($image_value)) {
                    $new_image_array = explode("\n", $img_json);
                    $new_alttext_array = explode("\n", $img_alt_text);
                    $new_magento_role_option_array = $mg_img_role_option;
                    $all_item_url = [];
                    $item_old_value = json_decode($image_value, true);
                    if (count($item_old_value) > 0) {
                        foreach ($item_old_value as $img) {
                            $all_item_url[] = $img['item_url'];
                        }
                    }
                    foreach ($new_image_array as $vv => $new_image_value) {
                        if (trim($new_image_value) != "" && $new_image_value != "no image") {
                            $item_url = explode("?", $new_image_value);
                            $media_image_explode = explode("/", $item_url[0]);
                            $img_altText_val = "";
                            if (isset($new_alttext_array[$vv])) {
                                if ($new_alttext_array[$vv] != "###" && strlen(trim($new_alttext_array[$vv])) > 0) {
                                    $img_altText_val = $new_alttext_array[$vv];
                                }
                            }
                            $curt_img_role = [];
                            if ($new_magento_role_option_array[$vv] != "###") {
                                $curt_img_role = $new_magento_role_option_array[$vv];
                            }
                            $find_video = strpos($new_image_value, "@@");
                            if (!$find_video) {
                                $image_detail[] = [
                                    "item_url" => $new_image_value,
                                    "alt_text" => $img_altText_val,
                                    "image_role" => $curt_img_role,
                                    "item_type" => 'IMAGE',
                                    "thum_url" => $item_url[0],
                                    "canto_md_id" => $canto_media_id[$vv],
                                    "is_import" => 0
                                ];
                                $total_new_values = count($image_detail);
                                if ($total_new_values > 1) {
                                    foreach ($image_detail as $nn => $n_img) {
                                        if ($n_img['item_type'] == "IMAGE" && $nn != ($total_new_values - 1)) {
                                            if ($new_magento_role_option_array[$vv] != "###") {
                                                $new_mg_role_array = (array)$new_magento_role_option_array[$vv];
                                                if (count($n_img["image_role"])>0 && count($new_mg_role_array)>0) {
                                                    $result_val=array_diff($n_img["image_role"], $new_mg_role_array);
                                                    $image_detail[$nn]["image_role"] = $result_val;
                                                }
                                            }
                                        }
                                    }
                                }
                                if (!in_array($item_url[0], $all_item_url)) {
                                    $diff_image_detail[] = [
                                        "item_url" => $new_image_value,
                                        "alt_text" => $img_altText_val,
                                        "image_role" => $curt_img_role,
                                        "item_type" => 'IMAGE',
                                        "thum_url" => $new_image_value,
                                        "canto_md_id" => $canto_media_id[$vv],
                                        "is_import" => 0
                                    ];
                                    if (count($item_old_value) > 0) {
                                        foreach ($item_old_value as $kv => $img) {
                                            if ($img['item_type'] == "IMAGE") {
                                                /* here changes by me but not tested */
                                                if ($new_magento_role_option_array[$vv] != "###") {
                                                    $new_mg_role_array = (array)$new_magento_role_option_array[$vv];
                                                    if (count($img["image_role"])>0 && count($new_mg_role_array)>0) {
                                                        $result_val=array_diff($img["image_role"], $new_mg_role_array);
                                                        $item_old_value[$kv]["image_role"] = $result_val;
                                                    }
                                                }
                                            }
                                        }
                                    }
                                    $total_new_value = count($diff_image_detail);
                                    if ($total_new_value > 1) {
                                        foreach ($diff_image_detail as $nn => $n_img) {
                                            if ($n_img['item_type'] == "IMAGE" && $nn != ($total_new_value - 1)) {
                                                if ($new_magento_role_option_array[$vv] != "###") {
                                                    $new_mg_role_array = (array)$new_magento_role_option_array[$vv];
                                                    if (count($n_img["image_role"])>0 && count($new_mg_role_array)>0) {
                                                        $result_val = array_diff(
                                                            $n_img["image_role"],
                                                            $new_mg_role_array
                                                        );
                                                        $diff_image_detail[$nn]["image_role"] = $result_val;
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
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
                                    "is_import" => $img['is_import']
                                ];
                            }
                            $total_new_value = count($new_image_detail);
                            if ($total_new_value > 1) {
                                foreach ($new_image_detail as $nn => $n_img) {
                                    if ($n_img['item_type'] == "IMAGE" && $nn != ($total_new_value - 1)) {
                                        if ($new_magento_role_option_array[$item_key] != "###") {
                                            $new_mg_role_array = (array)$new_magento_role_option_array[$item_key];
                                            if (count($n_img["image_role"]) > 0 && count($new_mg_role_array) > 0) {
                                                $result_val=array_diff($n_img["image_role"], $new_mg_role_array);
                                                $new_image_detail[$nn]["image_role"] = $result_val;
                                            }
                                        }
                                    }
                                }
                            }
                        } elseif ($img['item_type'] == 'VIDEO') {
                            // Keep a previously-synced video only if it still exists in
                            // Cmcpro. If it was deleted there, drop it on re-sync (and
                            // remember its media id to clean the tracking table).
                            if (!empty($all_current_ids)
                                && !in_array($img['canto_md_id'], $all_current_ids)
                            ) {
                                $removed_video_media_ids[] = $img['canto_md_id'];
                                continue;
                            }
                            $old_video_detail[] = [
                                "item_url" => $img['item_url'],
                                "image_role" => null,
                                "item_type" => $img['item_type'],
                                "thum_url" => $img['thum_url'],
                                "canto_md_id" => $img['canto_md_id']
                            ];
                        }
                    }
                    $this->removeMediaDataRows($product_sku_key, $removed_video_media_ids);
                    $array_merge = array_merge($new_image_detail, $diff_image_detail);
                    $final_array_merge = array_merge($image_detail, $old_video_detail);
                    $type = [];
                    $image = [];
                    $media_id = [];
                    foreach ($final_array_merge as $img) {
                        $type[] = $img['item_type'];
                        $image[] = $img['item_url'];
                        $media_id[] = $img['canto_md_id'];
                        $this->getDeleteMedaiDataTable($product_sku_key, $img['canto_md_id']);
                    }
                    $this->getInsertMedaiDataTable($product_sku_key, $media_id, $product_ids, $storeId);
                    $image_value_array = implode(',', $image);
                    $flag = 0;
                    if (in_array("IMAGE", $type) && in_array("VIDEO", $type)) {
                        $flag = 1;
                    } elseif (in_array("IMAGE", $type)) {
                        $flag = 2;
                    } elseif (in_array("VIDEO", $type)) {
                        $flag = 3;
                    }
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
                } else {
                    $new_image_array = explode("\n", $img_json);
                    $new_alttext_array = explode("\n", $img_alt_text);
                    $new_magento_role_option_array = $mg_img_role_option;
                    foreach ($new_image_array as $vv => $image_value) {
                        if (trim($image_value) != "" && $image_value != "no image") {
                            $img_altText_val = "";
                            if (isset($new_alttext_array[$vv])) {
                                if ($new_alttext_array[$vv] != "###" && strlen(trim($new_alttext_array[$vv])) > 0) {
                                    $img_altText_val = $new_alttext_array[$vv];
                                }
                            }
                            $curt_img_role = [];
                            if ($new_magento_role_option_array[$vv] != "###") {
                                $curt_img_role = $new_magento_role_option_array[$vv];
                            }
                            $find_video = strpos($image_value, "@@");
                            if (!$find_video) {
                                $image_detail[] = [
                                    "item_url" => $image_value,
                                    "alt_text" => $img_altText_val,
                                    "image_role" => $curt_img_role,
                                    "item_type" => 'IMAGE',
                                    "thum_url" => $image_value,
                                    "canto_md_id" => $canto_media_id[$vv],
                                    "is_import" => 0
                                ];
                            }
                            $total_new_value = count($image_detail);
                            if ($total_new_value > 1) {
                                foreach ($image_detail as $nn => $n_img) {
                                    if ($n_img['item_type'] == "IMAGE" && $nn != ($total_new_value - 1)) {
                                        if ($new_magento_role_option_array[$vv] != "###") {
                                            $new_mg_role_array = (array)$new_magento_role_option_array[$vv];
                                            if (count($n_img["image_role"]) > 0 && count($new_mg_role_array) > 0) {
                                                $result_val=array_diff($n_img["image_role"], $new_mg_role_array);
                                                $image_detail[$nn]["image_role"] = $result_val;
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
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
                    $flag = 0;
                    if (in_array("IMAGE", $type) && in_array("VIDEO", $type)) {
                        $flag = 1;
                    } elseif (in_array("IMAGE", $type)) {
                        $flag = 2;
                    } elseif (in_array("VIDEO", $type)) {
                        $flag = 3;
                    }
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
            } elseif ($select_attribute == "video") {
                if (!empty($image_value)) {
                    $new_video_array = explode("\n", $img_json);
                    $old_value_array = json_decode($image_value, true);
                    $old_item_url = [];
                    $old_image_details = [];
                    if (!empty($old_value_array)) {
                        foreach ($old_value_array as $value) {
                            $old_item_url[] = $value['item_url'];
                        }
                    }
                    foreach ($new_video_array as $vv => $video_value) {
                        $item_url = explode("@@", $video_value);
                        $thum_url = explode("@@", $video_value);
                        $media_video_explode = explode("/", $item_url[0]);
                        $find_video = strpos($video_value, "@@");
                        if ($find_video) {
                            if (!in_array($item_url[0], $old_item_url)) {
                                $video_detail[] = [
                                    "item_url" => $item_url[0],
                                    "image_role" => null,
                                    "item_type" => 'VIDEO',
                                    "thum_url" => $thum_url[1],
                                    "canto_md_id" => $canto_media_id[$vv]
                                ];
                            }
                        }
                    }
                    $array_merge = array_merge($old_value_array, $video_detail);
                    $v_m_id = [];
                    $type = [];
                    foreach ($array_merge as $img) {
                        $type[] = $img['item_type'];
                        $v_m_id[] = $img['canto_md_id'];
                        $this->getDeleteMedaiDataTable($product_sku_key, $img['canto_md_id']);
                    }
                    $this->getInsertMedaiDataTable($product_sku_key, $v_m_id, $product_ids, $storeId);
                    $flag = 0;
                    if (in_array("IMAGE", $type) && in_array("VIDEO", $type)) {
                        $flag = 1;
                    } elseif (in_array("IMAGE", $type)) {
                        $flag = 2;
                    } elseif (in_array("VIDEO", $type)) {
                        $flag = 3;
                    }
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
                } else {
                    $new_video_array = explode("\n", $img_json);
                    $video_detail = [];
                    foreach ($new_video_array as $vv => $video_value) {
                        $find_video = strpos($video_value, "@@");
                        if ($find_video) {
                            $item_url = explode("@@", $video_value);
                            $thum_url = explode("@@", $video_value);
                            $media_video_explode = explode("/", $item_url[0]);
                            $video_detail[] = [
                                "item_url" => $item_url[0],
                                "image_role" => null,
                                "item_type" => 'VIDEO',
                                "thum_url" => $thum_url[1],
                                "canto_md_id" => $canto_media_id[$vv]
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
                    $flag = 0;
                    if (in_array("IMAGE", $type) && in_array("VIDEO", $type)) {
                        $flag = 1;
                    } elseif (in_array("IMAGE", $type)) {
                        $flag = 2;
                    } elseif (in_array("VIDEO", $type)) {
                        $flag = 3;
                    }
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
            } elseif ($select_attribute == "document") {
                if (empty($doc_value)) {
                    $new_doc_array = explode("\n", $img_json);
                    $doc_detail = [];
                    foreach ($new_doc_array as $vv => $doc_value) {
                        if (empty($doc_value)) {
                            continue;
                        }
                        $doc_name = explode("@@", $doc_value);
                        $media_doc_explode = explode("/", $doc_name[0]);
                        $doc_detail[] = [
                            "item_url" => $this->localDocUrl($doc_name[0], $doc_name[1], $doc_name[2] ?? '', $product_sku_key, $canto_media_id[$vv]),
                            "item_type" => 'DOCUMENT',
                            "doc_name" => $doc_name[1],
                            "canto_md_id" => $canto_media_id[$vv]
                        ];
                    }
                    $new_value_array = json_encode($doc_detail, true);
                    if (!empty($doc_detail)) {
                        $this->getInsertDataTable([
                            'sku' => $product_sku_key,
                            'message' => implode(',', array_column($doc_detail, 'item_url')),
                            'data_type' => '2',
                            'lable' => 1
                        ]);
                    }
                    $this->productAction->updateAttributes(
                        [$product_ids],
                        ['canto_document' => $new_value_array],
                        $storeId
                    );
                } else {
                    $item_old_value = json_decode($doc_value, true);
                    $b_id = [];
                    if (is_array($item_old_value) && count($item_old_value) > 0) {
                        foreach ($item_old_value as $doc) {
                            if ($doc['item_type'] == 'DOCUMENT') {
                                $all_item_url[] = $doc['item_url'];
                                $b_id[] = $doc['canto_md_id'];
                            }
                        }
                    }
                    $new_doc_array = explode("\n", $img_json);
                    $canto_media_id = $canto_media_ids[$product_sku_key];
                    $doc_detail = [];
                    foreach ($new_doc_array as $vv => $doc_value) {
                        if (!empty($doc_value)) {
                            $item_url = explode("?", $doc_value);
                            $doc_name = explode("@@", $doc_value);
                            $media_doc_explode = explode("/", $item_url[0]);
                            if (!in_array($canto_media_id[$vv], $b_id)) {
                                $doc_detail[] = [
                                    "item_url" => $this->localDocUrl($doc_name[0], $doc_name[1], $doc_name[2] ?? '', $product_sku_key, $canto_media_id[$vv]),
                                    "item_type" => 'DOCUMENT',
                                    "doc_name" => $doc_name[1],
                                    "canto_md_id" => $canto_media_id[$vv],
                                ];
                            }
                        }
                    }
                    $array_merg = array_merge($item_old_value, $doc_detail);
                    // Log the full current document set every sync (like images).
                    if (!empty($array_merg)) {
                        $this->getInsertDataTable([
                            'sku' => $product_sku_key,
                            'message' => implode(',', array_column($array_merg, 'item_url')),
                            'data_type' => '2',
                            'lable' => 1
                        ]);
                    }
                    $new_value_array = json_encode($array_merg, true);
                    $this->productAction->updateAttributes(
                        [$product_ids],
                        ['canto_document' => $new_value_array],
                        $storeId
                    );
                }
            } elseif ($select_attribute == "all_attribute") {
                $new_image_array = explode("\n", $img_json);
                $new_alttext_array = explode("\n", $img_alt_text);
                $new_magento_role_option_array = $mg_img_role_option;
                foreach ($new_image_array as $vv => $image_value) {
                    if (trim($image_value) != "" && $image_value != "no image") {
                        $img_altText_val = "";
                        if (isset($new_alttext_array[$vv])) {
                            if ($new_alttext_array[$vv] != "###" && strlen(trim($new_alttext_array[$vv])) > 0) {
                                $img_altText_val = $new_alttext_array[$vv];
                            }
                        }
                        $curt_img_role = [];
                        if ($new_magento_role_option_array[$vv] != "###") {
                            $curt_img_role = $new_magento_role_option_array[$vv];
                        }
                        $find_video = strpos($image_value, "@@");
                        if (!$find_video) {
                            $image_detail[] = [
                                "item_url" => $image_value,
                                "plp_over_img_value" => $plp_over_img[$vv] ?? '',
                                "pdp_img_value" => $pdp_img[$vv] ?? '',
                                "alt_text" => $img_altText_val,
                                "image_role" => $curt_img_role,
                                "item_type" => 'IMAGE',
                                "thum_url" => $image_value,
                                "canto_md_id" => $canto_media_id[$vv],
                                "is_import" => 0
                            ];
                            // Logging is grouped once per SKU after the loop (see below).
                            $total_new_value = count($image_detail);
                            if ($total_new_value > 1) {
                                foreach ($image_detail as $nn => $n_img) {
                                    if ($n_img['item_type'] == "IMAGE" && $nn != ($total_new_value - 1)) {
                                        if ($new_magento_role_option_array[$vv] != "###") {
                                            $new_mg_role_array = (array)$new_magento_role_option_array[$vv];
                                            if (count($n_img["image_role"]) > 0 && count($new_mg_role_array) > 0) {
                                                $result_val=array_diff($n_img["image_role"], $new_mg_role_array);
                                                $image_detail[$nn]["image_role"] = $result_val;
                                            }
                                        }
                                    }
                                }
                            }
                        } else {
                            $item_url = explode("@@", $image_value);
                            $media_video_explode = explode("/", $item_url[0]);
                            $video_detail[] = [
                                "item_url" => $item_url[0],
                                "image_role" => null,
                                "item_type" => 'VIDEO',
                                "thum_url" => $item_url[1],
                                "canto_md_id" => $canto_media_id[$vv]
                            ];
                        }
                    }
                }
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
                // Log once per SKU (grouped) so the all-attribute sync reads like the
                // image/doc paths ("N assets" in one row instead of one row per asset).
                $grouped_images = [];
                $grouped_videos = [];
                foreach ($both_merge as $img) {
                    if (($img['item_type'] ?? '') === 'VIDEO') {
                        $grouped_videos[] = $img['item_url'];
                    } else {
                        $grouped_images[] = $img['item_url'];
                    }
                }
                if (!empty($grouped_images)) {
                    $this->getInsertDataTable([
                        'sku' => $product_sku_key,
                        'message' => implode(',', $grouped_images),
                        'data_type' => '1',
                        'lable' => 1
                    ]);
                }
                if (!empty($grouped_videos)) {
                    $this->getInsertDataTable([
                        'sku' => $product_sku_key,
                        'message' => implode(',', $grouped_videos),
                        'data_type' => '3',
                        'lable' => 1
                    ]);
                }
                $image_value_array = implode(',', $image);
                $flag = 0;
                if (in_array("IMAGE", $type) && in_array("VIDEO", $type)) {
                    $flag = 1;
                } elseif (in_array("IMAGE", $type)) {
                    $flag = 2;
                } elseif (in_array("VIDEO", $type)) {
                    $flag = 3;
                }
                $new_value_array = json_encode($both_merge, true);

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
        } catch (\Exception $e) {
            $this->insertLog($product_sku_key, $e->getMessage());
            return $result->setData([
                'status' => 0,
                'message' => 'Unable to update product data. Please check the Cmcpro synchronization log.'
            ]);
        }
    }
}