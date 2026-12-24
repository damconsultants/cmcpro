<?php

namespace DamConsultants\Cmcpro\Observer;

use Magento\Framework\Event\ObserverInterface;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MetaPropertyCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoTempDocDataCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoTempDataCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoMediaTableCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoSycDataCollectionFactory;

class ProductDataSaveAfter implements ObserverInterface
{
    /**
     * @var $cookieManager
     */
    protected $cookieManager;
    /**
     * @var $cookieMetadataFactory
     */
    protected $cookieMetadataFactory;
    /**
     * @var $productActionObject
     */
    protected $productActionObject;
    /**
     * @var $_cantosycData
     */
    protected $_cantosycData;
    /**
     * @var $datahelper
     */
    protected $datahelper;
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
     * @var $cantoTempData
     */
    protected $cantoTempData;
    /**
     * @var $cantoTempDataCollectionFactory
     */
    protected $cantoTempDataCollectionFactory;
    /**
     * @var $cantoTempDocData
     */
    protected $cantoTempDocData;
    /**
     * @var $cantoTempDocDataCollectionFactory
     */
    protected $cantoTempDocDataCollectionFactory;
    /**
     * @var $_collection
     */
    protected $_collection;
    /**
     * @var $_resource
     */
    protected $_resource;
    /**
     * @var $storeManagerInterface
     */
    protected $storeManagerInterface;
    /**
     * @var $messageManager
     */
    protected $messageManager;
    /**
     * @var $resultRedirectFactory
     */
    protected $resultRedirectFactory;
    /**
     * @var \Psr\Log\LoggerInterface
     */
    protected $logger;

    /**
     * Product save after
     * @param \Magento\Framework\Stdlib\CookieManagerInterface $cookieManager
     * @param \Magento\Framework\Stdlib\Cookie\CookieMetadataFactory $cookieMetadataFactory
     * @param \Magento\Catalog\Model\Product\Action $productActionObject
     * @param \DamConsultants\Cmcpro\Model\CantoSycDataFactory $cantosycData
     * @param CantoSycDataCollectionFactory $collection
     * @param \DamConsultants\Cmcpro\Model\CantoMediaTableFactory $cantoMediaTable
     * @param CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory
     * @param DamConsultants\Cmcpro\Model\CantoTempDataFactory $cantoTempData
     * @param CantoTempDataCollectionFactory $cantoTempDataCollectionFactory
     * @param \DamConsultants\Cmcpro\Model\CantoTempDocDataFactory $cantoTempDocData
     * @param CantoTempDocDataCollectionFactory $cantoTempDocDataCollectionFactory
     * @param \Magento\Framework\App\ResourceConnection $resource
     * @param \DamConsultants\Cmcpro\Helper\Data $DataHelper
     * @param MetaPropertyCollectionFactory $metaPropertyCollectionFactory
     * @param \Magento\Store\Model\StoreManagerInterface $storeManagerInterface
     * @param \Magento\Framework\Message\ManagerInterface $messageManager
     * @param \Magento\Backend\Model\View\Result\Redirect $resultRedirect
     * @param \Psr\Log\LoggerInterface $logger
     */

    public function __construct(
        \Magento\Framework\Stdlib\CookieManagerInterface $cookieManager,
        \Magento\Framework\Stdlib\Cookie\CookieMetadataFactory $cookieMetadataFactory,
        \Magento\Catalog\Model\Product\Action $productActionObject,
        \DamConsultants\Cmcpro\Model\CantoSycDataFactory $cantosycData,
        CantoSycDataCollectionFactory $collection,
        \DamConsultants\Cmcpro\Model\CantoMediaTableFactory $cantoMediaTable,
        CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory,
        \DamConsultants\Cmcpro\Model\CantoTempDataFactory $cantoTempData,
        CantoTempDataCollectionFactory $cantoTempDataCollectionFactory,
        \DamConsultants\Cmcpro\Model\CantoTempDocDataFactory $cantoTempDocData,
        CantoTempDocDataCollectionFactory $cantoTempDocDataCollectionFactory,
        \Magento\Framework\App\ResourceConnection $resource,
        \DamConsultants\Cmcpro\Helper\Data $DataHelper,
        MetaPropertyCollectionFactory $metaPropertyCollectionFactory,
        \Magento\Store\Model\StoreManagerInterface $storeManagerInterface,
        \Magento\Framework\Message\ManagerInterface $messageManager,
        \Magento\Backend\Model\View\Result\Redirect $resultRedirect,
        \Psr\Log\LoggerInterface $logger
    ) {
        $this->logger = $logger;
        $this->cookieManager = $cookieManager;
        $this->cookieMetadataFactory = $cookieMetadataFactory;
        $this->productActionObject = $productActionObject;
        $this->_cantosycData = $cantosycData;
        $this->datahelper = $DataHelper;
        $this->metaPropertyCollectionFactory = $metaPropertyCollectionFactory;
        $this->cantoMediaTable = $cantoMediaTable;
        $this->cantoMediaTableCollectionFactory = $cantoMediaTableCollectionFactory;
        $this->cantoTempData = $cantoTempData;
        $this->cantoTempDataCollectionFactory = $cantoTempDataCollectionFactory;
        $this->cantoTempDocData = $cantoTempDocData;
        $this->cantoTempDocDataCollectionFactory = $cantoTempDocDataCollectionFactory;
        $this->_collection = $collection;
        $this->_resource = $resource;
        $this->storeManagerInterface = $storeManagerInterface;
        $this->messageManager = $messageManager;
        $this->resultRedirectFactory = $resultRedirect;
    }
    /**
     * Execute
     *
     * @return $this
     * @param \Magento\Framework\Event\Observer $observer
     */
    public function execute(\Magento\Framework\Event\Observer $observer)
    {
        $product = $observer->getProduct();
        $productId = $observer->getProduct()->getId();
        $product_sku_key = $product->getData('sku');
        $canto_multi_img = $product->getData('canto_multi_img');
        /**Doing new code and new requirements for theines */
        $canto_document = $product->getData('canto_document');
        $storeId = $this->storeManagerInterface->getStore()->getId();
        $connection = $this->_resource->getConnection();
        $image_coockie_id = $this->cookieManager->getCookie('image_coockie_id');
        $doc_coockie_id = $this->cookieManager->getCookie('doc_coockie_id');
        $all_meta_properties = $metaProperty_collection = $this->metaPropertyCollectionFactory->create()->getData();
        $collection_data_value = [];
        $collection_data_slug_val = [];
        $document = "";
        $image = "";
        $imageTempApplied = false;
        $docTempApplied = false;
        if ($image_coockie_id != 0) {
            $cantoTempdata = $this->cantoTempDataCollectionFactory->create();
            $cantoTempdata->addFieldToFilter('id', $image_coockie_id)->load();
            foreach ($cantoTempdata as $record) {
                // Only apply the temp row when it belongs to the product being saved
                if ((int)$record['product_id'] === (int)$productId) {
                    $image = $record['value'];
                    $imageTempApplied = true;
                } else {
                    $this->logger->warning(sprintf(
                        'Cmcpro: image temp row %s belongs to product %s, not %s - ignoring stale cookie.',
                        $image_coockie_id,
                        $record['product_id'],
                        $productId
                    ));
                }
            }
            if (!$imageTempApplied) {
                $image = $canto_multi_img;
            }
        } else {
            $image = $canto_multi_img;
        }
        // Empty "Cmcpro Image and Video" submitted. This is ambiguous: it is either an
        // intentional "clear the field" (remove all Canto images) or a stale/accidental
        // empty form (one opened before a sync populated the field, or an unrelated save
        // such as a price change). Tell them apart by whether connector (canto_) images
        // still live in the product's gallery right now (the gallery is already persisted
        // when this save-after observer runs):
        //   some present => the user cleared only this field on a current form -> honour it
        //                   as a full clear, using "[]" (not "") so the plugin still runs
        //                   and drops the images from the gallery too.
        //   none present => the whole form was stale and already lost the gallery -> restore
        //                   the previous value so nothing is destroyed (plugin self-heals).
        if (empty($image) && !$imageTempApplied) {
            $origImage = $product->getOrigData('canto_multi_img');
            if (!empty($origImage)) {
                $galTable = $this->_resource->getTableName('catalog_product_entity_media_gallery');
                $gv2e = $this->_resource->getTableName('catalog_product_entity_media_gallery_value_to_entity');
                $galValues = $connection->fetchCol(
                    $connection->select()
                        ->from(['g' => $galTable], ['value'])
                        ->join(['m' => $gv2e], 'm.value_id = g.value_id', [])
                        ->where('m.entity_id = ?', (int)$productId)
                );
                $cantoInGallery = 0;
                foreach ($galValues as $gv) {
                    if (strpos(basename((string)$gv), 'canto_') === 0) {
                        $cantoInGallery++;
                    }
                }
                if ($cantoInGallery === 0) {
                    // stale/accidental empty form — restore so nothing is lost
                    $image = $origImage;
                } else {
                    // intentional clear — "[]" lets the plugin strip the gallery; the field
                    // is blanked after that in the write branch below
                    $image = '[]';
                }
            }
        }
        $new_canto_array = $image;
        $old_canto_array = $canto_multi_img;
        $image_details[] = [
            "old" => $canto_multi_img,
            "new" => $image
        ];
        if ($doc_coockie_id != 0) {
            $cantoTempdocdata = $this->cantoTempDocDataCollectionFactory->create();
            $cantoTempdocdata->addFieldToFilter('id', $doc_coockie_id)->load();
            foreach ($cantoTempdocdata as $recorddoc) {
                // Only apply the temp row when it belongs to the product being saved
                if ((int)$recorddoc['product_id'] === (int)$productId) {
                    $document = $recorddoc['value'];
                    $docTempApplied = true;
                } else {
                    $this->logger->warning(sprintf(
                        'Cmcpro: document temp row %s belongs to product %s, not %s - ignoring stale cookie.',
                        $doc_coockie_id,
                        $recorddoc['product_id'],
                        $productId
                    ));
                }
            }
            if (!$docTempApplied) {
                $document = $canto_document;
            }
        } else {
            $document = $canto_document;
        }
        if (count($metaProperty_collection) >= 1) {
            foreach ($metaProperty_collection as $key => $collection_value) {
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
                    'property_id' => $collection_value['property_id']
                ];
            }
        }
        if (isset($collection_data_slug_val["sku"]["property_id"])) {
            $metaProperty_Collections = $collection_data_slug_val["sku"]["property_id"];
            /******************************Document Section******************************************************************************** */
            if (isset($document)) {
                $this->productActionObject->updateAttributes([$productId], ['canto_document' => $document], $storeId);
                if ($docTempApplied) {
                    $this->cantoTempDocData->create()->load($doc_coockie_id)->delete();
                }
                $this->setCookieSafe('doc_coockie_id', 0);
            } else {
                $this->productActionObject->updateAttributes([$productId], ['canto_document' => ""], $storeId);
                if ($docTempApplied) {
                    $this->cantoTempDocData->create()->load($doc_coockie_id)->delete();
                }
                $this->setCookieSafe('doc_coockie_id', 0);
            }
            /***************************Video and Image Section ***************************************************************** */
            $video = "";
            $flag = 0;
            $type = [];
            $m_id = [];
            try {
                if (!empty($image)) {
                    $img_array = json_decode($image, true);
                    if (!is_array($img_array)) {
                        $img_array = [];
                    }
                    foreach ($img_array as $img) {
                        $type[] = $img['item_type'];
                        $m_id[] = $img['canto_md_id'];
                    }
                    // One cleanup per SKU keeping every media id still assigned to the product
                    $this->getDeleteMedaiDataTable($product_sku_key, $m_id);
                    $this->getInsertMedaiDataTable($product_sku_key, $m_id);
                    /*  IMAGE & VIDEO == 1
                    IMAGE == 2
                    VIDEO == 3 */
                    if (in_array("IMAGE", $type) && in_array("VIDEO", $type)) {
                        $flag = 1;
                    } elseif (in_array("IMAGE", $type)) {
                        $flag = 2;
                    } elseif (in_array("VIDEO", $type)) {
                        $flag = 3;
                    }
                    $this->productActionObject->updateAttributes([$productId], ['canto_isMain' => $flag], $storeId);
                    $this->productActionObject->updateAttributes(
                        [$productId],
                        ['canto_multi_img' => $image],
                        $storeId
                    );
                    // An intentional full-clear passes "[]" (not "") so the plugin above can
                    // still run and strip the images out of the gallery. Now that it has,
                    // store a blank value so the "Cmcpro Image and Video" field shows empty
                    // instead of a literal "[]".
                    if ($image === '[]') {
                        $this->productActionObject->updateAttributes(
                            [$productId],
                            ['canto_multi_img' => ''],
                            $storeId
                        );
                    }
                    if ($imageTempApplied) {
                        $this->cantoTempData->create()->load($image_coockie_id)->delete();
                    }
                    $this->setCookieSafe('image_coockie_id', 0);
                } else {
                    // canto_multi_img was emptied: deleting every media row for the SKU is intended
                    $this->getDeleteMedaiDataTable($product_sku_key, []);
                    $this->productActionObject->updateAttributes([$productId], ['canto_isMain' => ""], $storeId);
                    $this->productActionObject->updateAttributes(
                        [$productId],
                        ['canto_multi_img' => $image],
                        $storeId
                    );
                    $this->productActionObject->updateAttributes([$productId], ['canto_cron_sync' => ""], $storeId);
                    $this->productActionObject->updateAttributes([$productId], ['canto_auto_replace' => ""], $storeId);
                    if ($imageTempApplied) {
                        $this->cantoTempData->create()->load($image_coockie_id)->delete();
                    }
                    $this->setCookieSafe('image_coockie_id', 0);
                }
            } catch (\Exception $e) {
                $this->productActionObject->updateAttributes(
                    [$productId],
                    ['canto_multi_img' => $canto_multi_img],
                    $storeId
                );
                if ($imageTempApplied) {
                        $this->cantoTempData->create()->load($image_coockie_id)->delete();
                    }
                $this->setCookieSafe('image_coockie_id', 0);
            }
        }
    }

    /**
     * Set a public cookie, tolerating contexts with no HTTP response.
     *
     * This observer runs on every product save, including CLI / cron / API / import
     * saves where there is no response to attach a cookie to. Setting a cookie there
     * throws and would abort the save, so failures are swallowed — the cookie only
     * matters for the WYSIWYG/modal flow, which is always a web request.
     *
     * @param string $name
     * @param mixed $value
     * @return void
     */
    private function setCookieSafe($name, $value)
    {
        try {
            $metadata = $this->cookieMetadataFactory->createPublicCookieMetadata();
            $metadata->setDurationOneYear();
            $metadata->setPath('/');
            $metadata->setHttpOnly(false);
            $this->cookieManager->setPublicCookie($name, $value, $metadata);
        } catch (\Exception $e) {
            // No HTTP response (CLI / cron / API / import) — cookies are not applicable.
        }
    }
    /**
     * Is Json
     *
     * @param string $sku
     * @param array $m_id
     * @return $this
     */
    public function getInsertMedaiDataTable($sku, $m_id)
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
    }
    /**
     * Remove media table rows for the SKU whose media_id is not in the kept list.
     * Call once per SKU with the complete list of media ids that must survive.
     * An EMPTY keep list deletes every row for the SKU - that is the intended
     * behaviour when canto_multi_img has been emptied on the product.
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
        $model = $this->cantoMediaTableCollectionFactory->create();
        $model->addFieldToFilter('sku', ['eq' => [$sku]]);
        if (!empty($keep_media_ids)) {
            $model->addFieldToFilter('media_id', ['nin' => $keep_media_ids]);
        }
        $model->load();
        foreach ($model as $mdata) {
            $this->cantoMediaTable->create()->load($mdata['id'])->delete();
        }
    }
}
