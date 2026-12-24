<?php
namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use DamConsultants\Cmcpro\Model\CantoTempDocDataFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoTempDocDataCollectionFactory;

class AddDocDatas extends \Magento\Backend\App\Action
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
     * @var $resultJsonFactory
     */
    protected $resultJsonFactory;
    /**
     * @var $cookieManager
     */
    protected $cookieManager;
    /**
     * @var $cookieMetadataFactory
     */
    protected $cookieMetadataFactory;
    /**
     * @var $cantoTempDocData
     */
    protected $cantoTempDocData;
    /**
     * @var $cantoTempDocDataCollectionFactory
     */
    protected $cantoTempDocDataCollectionFactory;

    /**
     * Add Doc Data.
     *
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Magento\Framework\Controller\Result\JsonFactory $jsonFactory
     * @param \Magento\Framework\Stdlib\CookieManagerInterface $cookieManager
     * @param \Magento\Framework\Stdlib\Cookie\CookieMetadataFactory $cookieMetadataFactory
     * @param CantoTempDocDataFactory $cantoTempDocData
     * @param CantoTempDocDataCollectionFactory $cantoTempDocDataCollectionFactory
     */
    public function __construct(
        \Magento\Backend\App\Action\Context $context,
        \Magento\Framework\Controller\Result\JsonFactory $jsonFactory,
        \Magento\Framework\Stdlib\CookieManagerInterface $cookieManager,
        \Magento\Framework\Stdlib\Cookie\CookieMetadataFactory $cookieMetadataFactory,
        CantoTempDocDataFactory $cantoTempDocData,
        CantoTempDocDataCollectionFactory $cantoTempDocDataCollectionFactory
    ) {
        $this->resultJsonFactory = $jsonFactory;
        $this->cookieManager = $cookieManager;
        $this->cookieMetadataFactory = $cookieMetadataFactory;
        $this->cantoTempDocData = $cantoTempDocData;
        $this->cantoTempDocDataCollectionFactory = $cantoTempDocDataCollectionFactory;
        parent::__construct($context);
    }
    /**
     * Execute
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        $product_id = $this->getRequest()->getParam('product_id');
        $coockie_id = $this->getRequest()->getParam('doc_coockie_id');
        $canto_doc = $this->getRequest()->getParam('doc');
        try {
            if ($coockie_id == 0) {
                $lastAddedId = $this->saveNewRecord($canto_doc, $product_id);
            } else {
                $records = $this->cantoTempDocDataCollectionFactory->create();
                $records->addFieldToFilter('product_id', ['eq' => [$product_id]])->load();
                if ($records->getSize() == 0) {
                    $lastAddedId = $this->saveNewRecord($canto_doc, $product_id);
                } else {
                    $new_data = [
                        "value" => $canto_doc,
                        "product_id" => $product_id
                    ];
                    $cantoTempDocData = $this->cantoTempDocData->create();
                    $cantoTempDocData->load($coockie_id);
                    $cantoTempDocData->setData($new_data);
                    $cantoTempDocData->save();
                    $lastAddedId = $cantoTempDocData->getId();
                }
            }
            $publicCookieMetadata = $this->cookieMetadataFactory->createPublicCookieMetadata();
            $publicCookieMetadata->setDuration(self::COOKIE_DURATION);
            $publicCookieMetadata->setPath('/');
            $publicCookieMetadata->setHttpOnly(true);
            $this->cookieManager->setPublicCookie(
                'doc_coockie_id',
                $lastAddedId,
                $publicCookieMetadata
            );
            return $result->setData(['status' => 1, 'doc_coockie_id' => $lastAddedId]);
        } catch (\Exception $e) {
            return $result->setData(['status' => 0, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Save a new canto_temp_doc_data row and return its id
     *
     * @param mixed $canto_doc
     * @param mixed $product_id
     * @return mixed
     */
    private function saveNewRecord($canto_doc, $product_id)
    {
        $data = [
            "value" => $canto_doc,
            "product_id" => $product_id
        ];
        $cantoTempDocData = $this->cantoTempDocData->create();
        $cantoTempDocData->setData($data);
        $cantoTempDocData->save();
        return $cantoTempDocData->getId();
    }
}
