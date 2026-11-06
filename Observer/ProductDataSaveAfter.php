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
        \Magento\Backend\Model\View\Result\Redirect $resultRedirect
    ) {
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
        if ($image_coockie_id != 0) {
            $cantoTempdata = $this->cantoTempDataCollectionFactory->create();
            $cantoTempdata->addFieldToFilter('id', $image_coockie_id)->load();
            if (isset($cantoTempdata)) {
                foreach ($cantoTempdata as $record) {
                    $image = $record['value'];
                }
            }
        } else {
            $image = $canto_multi_img;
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
            if (isset($cantoTempdocdata)) {
                foreach ($cantoTempdocdata as $recorddoc) {
                    $document = $recorddoc['value'];
                }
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
                $this->cantoTempDocData->create()->load($doc_coockie_id)->delete();
                $publicCookieMetadata = $this->cookieMetadataFactory->createPublicCookieMetadata();
                $publicCookieMetadata->setDurationOneYear();
                $publicCookieMetadata->setPath('/');
                $publicCookieMetadata->setHttpOnly(false);

                $this->cookieManager->setPublicCookie(
                    'doc_coockie_id',
                    0,
                    $publicCookieMetadata
                );
            } else {
                $this->productActionObject->updateAttributes([$productId], ['canto_document' => ""], $storeId);
                $this->cantoTempDocData->create()->load($doc_coockie_id)->delete();
                $publicCookieMetadata = $this->cookieMetadataFactory->createPublicCookieMetadata();
                $publicCookieMetadata->setDurationOneYear();
                $publicCookieMetadata->setPath('/');
                $publicCookieMetadata->setHttpOnly(false);

                $this->cookieManager->setPublicCookie(
                    'doc_coockie_id',
                    0,
                    $publicCookieMetadata
                );
            }
            /***************************Video and Image Section ***************************************************************** */
            $video = "";
            $flag = 0;
            $type = [];
            $m_id = [];
            try {
                if (!empty($image)) {
                    $img_array = json_decode($image, true);
                    foreach ($img_array as $img) {
                        $type[] = $img['item_type'];
                        $m_id[] = $img['canto_md_id'];
                        $this->getDeleteMedaiDataTable($product_sku_key, $img['canto_md_id']);
                    }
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
                    $this->cantoTempData->create()->load($image_coockie_id)->delete();
                    $publicCookieMetadata = $this->cookieMetadataFactory->createPublicCookieMetadata();
                    $publicCookieMetadata->setDurationOneYear();
                    $publicCookieMetadata->setPath('/');
                    $publicCookieMetadata->setHttpOnly(false);
                    $this->cookieManager->setPublicCookie(
                        'image_coockie_id',
                        0,
                        $publicCookieMetadata
                    );
                } else {
                    $this->getDeleteMedaiDataTable($product_sku_key, $m_id);
                    $this->productActionObject->updateAttributes([$productId], ['canto_isMain' => ""], $storeId);
                    $this->productActionObject->updateAttributes(
                        [$productId],
                        ['canto_multi_img' => $image],
                        $storeId
                    );
                    $this->productActionObject->updateAttributes([$productId], ['canto_cron_sync' => ""], $storeId);
                    $this->productActionObject->updateAttributes([$productId], ['canto_auto_replace' => ""], $storeId);
                    $this->cantoTempData->create()->load($image_coockie_id)->delete();
                    $publicCookieMetadata = $this->cookieMetadataFactory->createPublicCookieMetadata();
                    $publicCookieMetadata->setDurationOneYear();
                    $publicCookieMetadata->setPath('/');
                    $publicCookieMetadata->setHttpOnly(false);
                    $this->cookieManager->setPublicCookie(
                        'image_coockie_id',
                        0,
                        $publicCookieMetadata
                    );
                }
            } catch (\Exception $e) {
                $this->productActionObject->updateAttributes(
                    [$productId],
                    ['canto_multi_img' => $canto_multi_img],
                    $storeId
                );
                $this->cantoTempData->create()->load($image_coockie_id)->delete();
                $publicCookieMetadata = $this->cookieMetadataFactory->createPublicCookieMetadata();
                $publicCookieMetadata->setDurationOneYear();
                $publicCookieMetadata->setPath('/');
                $publicCookieMetadata->setHttpOnly(false);
                $this->cookieManager->setPublicCookie(
                    'image_coockie_id',
                    0,
                    $publicCookieMetadata
                );
            }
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
     * Is Json
     *
     * @param string $sku
     * @param array $media_id
     * @return $this
     */
    public function getDeleteMedaiDataTable($sku, $media_id)
    {
        $model = $this->cantoMediaTableCollectionFactory->create();
        $model->addFieldToFilter('sku', ['eq' => [$sku]])->load();
        foreach ($model as $mdata) {
            if ($mdata['media_id'] != $media_id) {
                $this->cantoMediaTable->create()->load($mdata['id'])->delete();

            }
        }
    }
}
