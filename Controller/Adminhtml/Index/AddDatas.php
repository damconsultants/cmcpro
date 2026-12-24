<?php
namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use DamConsultants\Cmcpro\Model\CantoTempDataFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoTempDataCollectionFactory;
use DamConsultants\Cmcpro\Model\CantoTempDocDataFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoTempDocDataCollectionFactory;

class AddDatas extends \Magento\Backend\App\Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::import';

    /**
     * Cookie lifetime in seconds
     */
    private const COOKIE_DURATION = 86400;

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
     * @param CantoTempDataFactory $cantoTempData
     * @param CantoTempDataCollectionFactory $cantoTempDataCollectionFactory
     * @param CantoTempDocDataFactory $cantoTempDocData
     * @param CantoTempDocDataCollectionFactory $cantoTempDocDataCollectionFactory
     */
    public function __construct(
        \Magento\Backend\App\Action\Context $context,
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
        CantoTempDataFactory $cantoTempData,
        CantoTempDataCollectionFactory $cantoTempDataCollectionFactory,
        CantoTempDocDataFactory $cantoTempDocData,
        CantoTempDocDataCollectionFactory $cantoTempDocDataCollectionFactory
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
        $this->cantoTempData = $cantoTempData;
        $this->cantoTempDataCollectionFactory = $cantoTempDataCollectionFactory;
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
        $result = $this->resultJsonFactory->create();
        $product_id = $this->getRequest()->getParam('product_id');
        $coockie_id = $this->getRequest()->getParam('image_coockie_id');
        $canto_image = $this->getRequest()->getParam('image');
        try {
            if ($coockie_id == 0) {
                $lastAddedId = $this->saveNewRecord($canto_image, $product_id);
            } else {
                $records = $this->cantoTempDataCollectionFactory->create();
                $records->addFieldToFilter('product_id', ['eq' => [$product_id]])->load();
                if ($records->getSize() == 0) {
                    $lastAddedId = $this->saveNewRecord($canto_image, $product_id);
                } else {
                    $new_data = [
                        "value" => $canto_image,
                        "product_id" => $product_id
                    ];
                    $cantoTempData = $this->cantoTempData->create();
                    $cantoTempData->load($coockie_id);
                    $cantoTempData->setData($new_data);
                    $cantoTempData->save();
                    $lastAddedId = $cantoTempData->getId();
                }
            }
            $publicCookieMetadata = $this->cookieMetadataFactory->createPublicCookieMetadata();
            $publicCookieMetadata->setDuration(self::COOKIE_DURATION);
            $publicCookieMetadata->setPath('/');
            $publicCookieMetadata->setHttpOnly(true);
            $this->cookieManager->setPublicCookie(
                'image_coockie_id',
                $lastAddedId,
                $publicCookieMetadata
            );
            return $result->setData(['status' => 1, 'image_coockie_id' => $lastAddedId]);
        } catch (\Exception $e) {
            return $result->setData(['status' => 0, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Save a new canto_temp_data row and return its id
     *
     * @param mixed $canto_image
     * @param mixed $product_id
     * @return mixed
     */
    private function saveNewRecord($canto_image, $product_id)
    {
        $data = [
            "value" => $canto_image,
            "product_id" => $product_id
        ];
        $cantoTempData = $this->cantoTempData->create();
        $cantoTempData->setData($data);
        $cantoTempData->save();
        return $cantoTempData->getId();
    }
}
