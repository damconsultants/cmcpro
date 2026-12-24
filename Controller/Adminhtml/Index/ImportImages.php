<?php
namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

class ImportImages extends \Magento\Backend\App\Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::import';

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
     * @var $logger
     */
    protected $logger;

    /**
     * Import Image.
     *
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Magento\Framework\View\Result\PageFactory $pageFactory
     * @param \Magento\Catalog\Model\Product $product
     * @param \Magento\Framework\Filesystem\Io\File $file
     * @param \Magento\Framework\Filesystem\Driver\File $driverFile
     * @param \Magento\Framework\Controller\Result\JsonFactory $jsonFactory
     * @param \Magento\Catalog\Model\Product\Action $productActionObject
     * @param \Magento\Framework\Stdlib\CookieManagerInterface $cookieManager
     * @param \Magento\Store\Model\StoreManagerInterface $storeManagerInterface
     * @param \Magento\Framework\Registry $registry
     * @param \Psr\Log\LoggerInterface $logger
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
        \Psr\Log\LoggerInterface $logger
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
        $this->logger = $logger;
        return parent::__construct($context);
    }

    /**
     * Execute
     *
     * @return $this
     */
    public function execute()
    {
        $id = $this->getRequest()->getParam('product_id');
        $sku = $this->getRequest()->getParam('sku');
        $storeId = $this->storeManagerInterface->getStore()->getId();
        $canto_multi_img = $this->getRequest()->getParam('canto_in');
        $canto_image = $this->getRequest()->getParam('image');
        $old_image_array = [];
        $new_image_json = [];
        $image = $this->cookieManager->getCookie('canto_image');
        $result = $this->resultJsonFactory->create();
        $storeId = $this->storeManagerInterface->getStore()->getId();
        try {
            $img_array = [];
            if (!empty($canto_image)) {
                $img_array =  json_decode($canto_image, true);
            } elseif (!empty($image)) {
                $img_array =  json_decode($image, true);
            } elseif (!empty($canto_multi_img)) {
                $img_array =  json_decode($canto_multi_img, true);
            }
            if (!is_array($img_array)) {
                $img_array = [];
            }
            // The gallery download/add is handled centrally by ImportToGalleryPlugin when
            // canto_multi_img is written below - the same path a normal product save uses.
            // This controller only flags the rows as imported for the UI and persists the
            // attribute; fetching/adding the images here as well produced duplicate,
            // differently named gallery files the plugin did not manage.
            foreach ($img_array as $k => $item) {
                if (isset($item['item_type']) && $item['item_type'] == 'IMAGE'
                    && trim((string) ($item['item_url'] ?? '')) !== ''
                    && isset($item['is_import']) && $item['is_import'] == "0"
                ) {
                    $img_array[$k]['is_import'] = "1";
                }
            }
            $array_json = json_encode($img_array, true);
            $updated_values = [
                'canto_multi_img' => $array_json,
            ];
            $this->productActionObject->updateAttributes(
                [$id],
                $updated_values,
                $storeId
            );
            $res_data = [];
            $res_data['data']  = $img_array;
            $res_data['status'] = 1;
            $res_data['msg'] = "Image Import in Folder Successfully..!";
            $result_data = $result->setData(['status' => 1, 'message' => 'Image Import in Folder Successfully..!']);
            return $result_data;
        } catch (\Exception $e) {
            $this->logger->critical($e->getMessage());
            return $result->setData(['status' => 0, 'message' => $e->getMessage()]);
        }
    }
}
