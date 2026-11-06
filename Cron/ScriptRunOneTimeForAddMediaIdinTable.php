<?php

namespace DamConsultants\Cmcpro\Cron;

use Exception;
use \Psr\Log\LoggerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Catalog\Model\ProductRepository;
use Magento\Catalog\Model\Product\Action;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MetaPropertyCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\ApiCantoMediaTableCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoMediaTableCollectionFactory;

class ScriptRunOneTimeForAddMediaIdinTable
{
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
        \Magento\Framework\App\ResourceConnection $resouce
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
    }
    /**
     * Execute
     *
     * @return boolean
     */
    public function execute()
    {
        try {
            $storeId = $this->storeManagerInterface->getStore()->getId();
            $product_collection = $this->collectionFactory->create();
            $product_collection->getSelect()->limit(500);
            $product_collection->addAttributeToSelect('*')
            ->addAttributeToFilter(
                [
                    ['attribute' => 'canto_multi_img', 'notnull' => true]
                ]
            )
            ->addAttributeToFilter(
                [
                    ['attribute' => 'canto_delete_cron', 'null' => true]
                ]
            )
            ->load();
            $productSku_array = [];
            foreach ($product_collection->getData() as $product) {
                $productSku_array[] = $product['sku'];
            }
            foreach ($productSku_array as $sku) {
                $_product = $this->_productRepository->get($sku);
                $product_ids = $_product->getId();
                $image_value = $_product->getCantoMultiImg();
                $item_old_value = json_decode($image_value, true);
                $model = $this->cantoMediaTable->create();
                foreach ($item_old_value as $value) {
                    $m_id = trim($value['canto_md_id']);
                    $modelCollection = $this->cantoMediaTableCollectionFactory->create()
                    ->addFieldToFilter('sku', ['eq' => [$sku]])
                    ->addFieldToFilter('media_id', ['eq' => [$m_id]])->load();
                    if (count($modelCollection) == 0) {
                        $data = [
                            "sku" => $sku,
                            "media_id" => $m_id,
                            "status" => "1"
                        ];
                        $model->setData($data);
                        $model->save();
                    }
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
        } catch (\Exception $e) {
            $this->logger->info($e->getMessage());
        }
    }
}
