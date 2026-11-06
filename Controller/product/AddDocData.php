<?php
namespace DamConsultants\Cmcpro\Controller\Product;

use DamConsultants\Cmcpro\Model\CantoTempDocDataFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoTempDocDataCollectionFactory;

class AddDocData extends \Magento\Framework\App\Action\Action
{
    /**
     * @var $_pageFactory
     */
    protected $_pageFactory;
    /**
     * @var $_product
     */
    protected $_product;
    /**
     * @var $file
     */
    protected $file;
    /**
     * @var $resultJsonFactory
     */
    protected $resultJsonFactory;
    /**
     * @var $driverFile
     */
    protected $driverFile;
    /**
     * @var $storeManagerInterface
     */
    protected $storeManagerInterface;
    /**
     * @var $cookieManager
     */
    protected $cookieManager;
    /**
     * @var $productActionObject
     */
    protected $productActionObject;
    /**
     * @var $_registry
     */
    protected $_registry;
    /**
     * @var $_resource
     */
    protected $_resource;
    /**
     * @var $cookieMetadataFactory
     */
    protected $cookieMetadataFactory;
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
     * Add Data.
     *
     * @param \Magento\Framework\App\Action\Context $context
     * @param \Magento\Framework\View\Result\PageFactory $pageFactory
     * @param \Magento\Catalog\Model\Product $product
     * @param \Magento\Framework\Filesystem\Io\File $file
     * @param \Magento\Framework\Filesystem\Driver\File $driverFile
     * @param \Magento\Framework\Controller\Result\JsonFactory $jsonFactory
     * @param \Magento\Catalog\Model\Product\Action $productActionObject
     * @param \Magento\Framework\Stdlib\CookieManagerInterface $cookieManager
     * @param \Magento\Store\Model\StoreManagerInterface $storeManagerInterface
     * @param \Magento\Framework\Registry $registry
     * @param \Magento\Framework\App\ResourceConnection $resource
     * @param \Magento\Framework\Stdlib\Cookie\CookieMetadataFactory $cookieMetadataFactory
     * @param CantoTempDocDataFactory $cantoTempDocData
     * @param CantoTempDocDataCollectionFactory $cantoTempDocDataCollectionFactory
     */
    public function __construct(
        \Magento\Framework\App\Action\Context $context,
        \Magento\Framework\View\Result\PageFactory $pageFactory,
        \Magento\Catalog\Model\Product $product,
        \Magento\Framework\Filesystem\Io\File $file,
        \Magento\Framework\Filesystem\Driver\File $driverFile,
        \Magento\Framework\Controller\Result\JsonFactory $jsonFactory,
        \Magento\Catalog\Model\Product\Action $productActionObject,
        \Magento\Framework\Stdlib\CookieManagerInterface $cookieManager,
        \Magento\Store\Model\StoreManagerInterface $storeManagerInterface,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\App\ResourceConnection $resource,
        \Magento\Framework\Stdlib\Cookie\CookieMetadataFactory $cookieMetadataFactory,
        CantoTempDocDataFactory $cantoTempDocData,
        CantoTempDocDataCollectionFactory $cantoTempDocDataCollectionFactory,
    ) {
        $this->_pageFactory = $pageFactory;
        $this->_product = $product;
        $this->file = $file;
        $this->resultJsonFactory = $jsonFactory;
        $this->driverFile = $driverFile;
        $this->storeManagerInterface = $storeManagerInterface;
        $this->cookieManager = $cookieManager;
        $this->productActionObject = $productActionObject;
        $this->_registry = $registry;
        $this->_resource = $resource;
        $this->cookieMetadataFactory = $cookieMetadataFactory;
        $this->cantoTempDocData = $cantoTempDocData;
        $this->cantoTempDocDataCollectionFactory = $cantoTempDocDataCollectionFactory;
        return parent::__construct($context);
    }
    /**
     * Execute
     *
     * @return $this
     */
    public function execute()
    {
        $product_id = $this->getRequest()->getParam('product_id');
        $coockie_id = $this->getRequest()->getParam('doc_coockie_id');
        $canto_doc = $this->getRequest()->getParam('doc');
        if ($coockie_id == 0) {
            $data = [
                "value" => $canto_doc,
                "product_id" => $product_id
            ];
            $cantoTempDocData = $this->cantoTempDocData->create();
            $cantoTempDocData->setData($data);
            $cantoTempDocData->save();
            $collectionData = $this->cantoTempDocDataCollectionFactory->create()->load();
            if (!empty($collectionData)) {
                $lastAddedId = "";
                foreach ($collectionData as $data) {
                    $lastAddedId = $data['id'];
                }
            }
        } else {
            $records = $this->cantoTempDocDataCollectionFactory->create();
            $records->addFieldToFilter('product_id', ['eq' => [$product_id]])->load();
            if (empty($records)) {
                $data = [
                    "value" => $canto_doc,
                    "product_id" => $product_id
                ];
                $cantoTempDocData = $this->cantoTempDocData->create();
                $cantoTempDocData->setData($data);
                $cantoTempDocData->save();
                $collectionData = $this->cantoTempDocDataCollectionFactory->create()->load();
                if (!empty($collectionData)) {
                    $lastAddedId = "";
                    foreach ($collectionData as $data) {
                        $lastAddedId = $data['id'];
                    }
                }
            } else {
                $new_data = [
                    "value" => $canto_doc,
                    "product_id" => $product_id
                ];
                $cantoTempDocData = $this->cantoTempDocData->create();
                $cantoTempDocData->load($coockie_id);
                $cantoTempDocData->setData($new_data);
                $cantoTempDocData->save();
                $lastAddedId = $coockie_id;
            }
        }
        $publicCookieMetadata = $this->cookieMetadataFactory->createPublicCookieMetadata();
        $publicCookieMetadata->setDurationOneYear();
        $publicCookieMetadata->setPath('/');
        $publicCookieMetadata->setHttpOnly(false);
        $this->cookieManager->setPublicCookie(
            'doc_coockie_id',
            $lastAddedId,
            $publicCookieMetadata
        );
    }
}
