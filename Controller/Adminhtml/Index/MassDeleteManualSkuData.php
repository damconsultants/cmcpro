<?php
namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\ResultFactory;
use Magento\Ui\Component\MassAction\Filter;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MagentoSkuCollectionFactory;

class MassDeleteManualSkuData extends Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::manual_cron_massdelete';

    /**
     * @var $collectionFactory
     */
    public $collectionFactory;
    /**
     * @var $filter
     */
    public $filter;
    /**
     * @var $magentoSku
     */
    protected $magentoSku;
    /**
     * Mass Delete
     *
     * @param Context $context
     * @param Filter $filter
     * @param MagentoSkuCollectionFactory $collectionFactory
     * @param \DamConsultants\Cmcpro\Model\MagentoSkuFactory $MagentoSkuFactory
     */
    public function __construct(
        Context $context,
        Filter $filter,
        MagentoSkuCollectionFactory $collectionFactory,
        \DamConsultants\Cmcpro\Model\MagentoSkuFactory $MagentoSkuFactory
    ) {
        $this->filter = $filter;
        $this->collectionFactory = $collectionFactory;
        $this->magentoSku = $MagentoSkuFactory;
        parent::__construct($context);
    }
    /**
     * Execute
     */
    public function execute()
    {
        try {
            $collection = $this->filter->getCollection($this->collectionFactory->create());

            $count = 0;
            foreach ($collection as $model) {
                $model->delete();
                $count++;
            }
            $this->messageManager->addSuccessMessage(__('A total of %1 data(s) have been deleted.', $count));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(__($e->getMessage()));
        }
        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setPath('canto/index/sku');
    }
}
