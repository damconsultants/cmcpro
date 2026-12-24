<?php

namespace DamConsultants\Cmcpro\Cron;

use Exception;
use \Psr\Log\LoggerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Catalog\Model\ProductRepository;
use Magento\Catalog\Model\Product\Action;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MetaPropertyCollectionFactory;
use Magento\Framework\App\Cache\Manager as CacheManager;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\ApiCantoMediaTableCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoMediaTableCollectionFactory;

class DeleteValue
{
    /**
     * @var int Number of products actually modified during the run
     */
    private $modifiedProducts = 0;
    /**
     * @var \Psr\Log\LoggerInterface
     */
    protected $logger;
    /**
     * @var CacheManager
     */
    protected $cacheManager;
    /**
     * @var $datahelper
     */
    protected $datahelper;
    /**
     * @var $configWriter
     */
    protected $configWriter;
    /**
     * @var $storeManagerInterface
     */
    protected $storeManagerInterface;
    /**
     * @var $_productRepository
     */
    protected $_productRepository;
    /**
     * @var $action
     */
    protected $action;
    /**
     * @var $_cantosycData
     */
    protected $_cantosycData;
    /**
     * @var $collectionFactory
     */
    protected $collectionFactory;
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
     * @var $resouce
     */
    protected $resouce;
    /**
     * @var $ApiCantoMediaTable
     */
    protected $ApiCantoMediaTable;
    /**
     * @var $ApiCantoMediaTableCollection
     */
    protected $ApiCantoMediaTableCollection;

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
     * @param \DamConsultants\Cmcpro\Model\ApiCantoMediaTableFactory $ApiCantoMediaTable
     * @param ApiCantoMediaTableCollectionFactory $ApiCantoMediaTableCollection
     * @param Action $action
     * @param MetaPropertyCollectionFactory $metaPropertyCollectionFactory
     * @param \Magento\Framework\App\Config\Storage\WriterInterface $configWriter
     * @param \Magento\Framework\App\ResourceConnection $resouce
     * @param CacheManager $cacheManager
     */
    public function __construct(
        LoggerInterface $logger,
        ProductRepository $productRepository,
        \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory $collectionFactory,
        StoreManagerInterface $storeManagerInterface,
        \DamConsultants\Cmcpro\Helper\Data $DataHelper,
        \DamConsultants\Cmcpro\Model\CantoDeleteDataFactory $cantosycData,
        \DamConsultants\Cmcpro\Model\CantoMediaTableFactory $cantoMediaTable,
        CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory,
        \DamConsultants\Cmcpro\Model\ApiCantoMediaTableFactory $ApiCantoMediaTable,
        ApiCantoMediaTableCollectionFactory $ApiCantoMediaTableCollection,
        Action $action,
        MetaPropertyCollectionFactory $metaPropertyCollectionFactory,
        \Magento\Framework\App\Config\Storage\WriterInterface $configWriter,
        \Magento\Framework\App\ResourceConnection $resouce,
        CacheManager $cacheManager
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
        $this->ApiCantoMediaTable = $ApiCantoMediaTable;
        $this->ApiCantoMediaTableCollection = $ApiCantoMediaTableCollection;
        $this->storeManagerInterface = $storeManagerInterface;
        $this->configWriter = $configWriter;
        $this->resouce = $resouce;
        $this->cacheManager = $cacheManager;
    }

    /**
     * Execute
     *
     * @return boolean
     */
    public function execute()
    {
        try {
            $enable = $this->datahelper->getDeleteCronEnable();
            if (!$enable) {
                return false;
            }
            $path = 'cronimageconfig/delete_cron_canto/delete_cron_last_time';
            $isCofigPathExits = $this->datahelper->getStoreConfig($path);
            if (!$isCofigPathExits) {
                $current_time = time();
                $formattedDate = date('Y-m-d H:i:s', $current_time);
                $scope = 'default';
                $add_time = $this->configWriter->save($path, $formattedDate, $scope, $scopeId = 0);
            } else {
                $current_time = $this->datahelper->getDeleteCron($path);
            }
            $canto_auth["last_cron_time"] = $current_time;
            $get_api_delete_details = $this->datahelper->getCheckCantoSideDeleteData($canto_auth);
            $response = json_decode($get_api_delete_details, true);
            $this->processDeletedAssets($response);
            $new_current_time = time();
            $newformattedDate = date('Y-m-d H:i:s', $new_current_time);
            $scope = 'default';
            $update_time = $this->configWriter->save($path, $newformattedDate, $scope, $scopeId = 0);
            // Only invalidate the affected cache types, and only when products were actually modified
            if ($this->modifiedProducts > 0) {
                $this->cacheManager->clean([
                    \Magento\Framework\App\Cache\Type\Block::TYPE_IDENTIFIER,
                    \Magento\PageCache\Model\Cache\Type::TYPE_IDENTIFIER
                ]);
            }
        } catch (\Exception $e) {
            $this->logger->info($e->getMessage());
        }
    }

    /**
     * Remove assets deleted on the Cmcpro side from products and the media table
     *
     * @param array $response
     * @return void
     */
    private function processDeletedAssets($response)
    {
        if (!is_array($response)
            || !isset($response['status'])
            || $response['status'] != 1
            || !isset($response['data'])
            || !is_array($response['data'])
            || count($response['data']) <= 0
        ) {
            return;
        }
        foreach ($response['data'] as $delete_api_data) {
            if (!isset($delete_api_data["id"])) {
                continue;
            }
            $isDelete = $this->getDeleteMedaiDataTable($delete_api_data['id']);
            if ($isDelete) {
                $this->getInsertApiMediaTable($delete_api_data['id']);
            }
        }
    }

    /**
     * Execute
     *
     * @param string $id
     * @param string $sku
     * @return boolean
     */
    public function getInsertDataTable($id, $sku)
    {
        $model = $this->_cantosycData->create();
        $data_image_data = [
            'sku' => $sku,
            'media_id' => $id
        ];
        $model->setData($data_image_data);
        $model->save();
    }

    /**
     * Execute
     *
     * @param string $insert_data
     * @return boolean
     */
    public function getInsertApiMediaTable($insert_data)
    {
        $model = $this->ApiCantoMediaTable->create();
        $modelCollection = $this->ApiCantoMediaTableCollection->create()
        ->addFieldToFilter('media_id', ['eq' => [$insert_data]])->load();
        if (count($modelCollection) == 0) {
            $data_image_data = [
                'media_id' => trim($insert_data)
            ];
            $model->setData($data_image_data);
            $model->save();
        }
    }

    /**
     * Execute
     *
     * @param string $media_id
     * @return boolean
     */
    public function getDeleteMedaiDataTable($media_id)
    {
        $image_detail = [];
        $storeId = $this->storeManagerInterface->getStore()->getId();
        $model = $this->cantoMediaTableCollectionFactory->create()
        ->addFieldToFilter('media_id', ['eq' => [$media_id]])->load();
        if (count($model->getData()) == 0) {
            return true;
        } else {
            foreach ($model as $m_data) {
                $_product = $this->_productRepository->get($m_data->getSku());
                $product_ids = $_product->getId();
                $image_value = $_product->getCantoMultiImg();
                if (!empty($image_value)) {
                    $item_old_value = json_decode($image_value, true);
                    if (!is_array($item_old_value)) {
                        $item_old_value = [];
                    }
                    $newArraydata = $this->removeElementByCantoId($item_old_value, $media_id, $m_data->getSku());
                    $jsonArray = array_values($newArraydata);
                    $newArrayJson = json_encode($jsonArray, true);
                    $_product->setData('canto_multi_img', $newArrayJson);
                    // Each loop iteration saves a different product, so the save cannot move out of the loop
                    $this->_productRepository->save($_product);
                    $this->modifiedProducts++;
                }
                $this->cantoMediaTable->create()->load($m_data->getId())->delete();
                // Release per-product memory: ProductRepository caches every loaded
                // product, which otherwise grows unbounded when Canto returns a large
                // batch of deletions in one run (risking an OOM on a low-RAM host).
                if (method_exists($this->_productRepository, 'cleanCache')) {
                    $this->_productRepository->cleanCache();
                }
                gc_collect_cycles();
            }
            return false;
        }
    }

    /**
     * Execute
     *
     * @param array $array
     * @param string $id
     * @param string $sku
     * @return array
     */
    public function removeElementByCantoId($array, $id, $sku)
    {
        foreach ($array as $key => $value) {
            if (trim($value['canto_md_id']) === $id) {
                $this->getInsertDataTable($id, $sku);
                unset($array[$key]);
            }
        }
        return $array;
    }
}
