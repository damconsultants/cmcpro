<?php
namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\ResultFactory;
use Magento\Ui\Component\MassAction\Filter;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoAutoReplaceDataCollectionFactory;

class MassDeleteCronAutoData extends Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::delete';

    /**
     * @var collectionFactory.
     *
     */
    public $collectionFactory;
    /**
     * @var filter.
     *
     */
    public $filter;
    /**
     * @var cantoFactory.
     *
     */
    protected $cantoFactory;
    /**
     * Get Sku.
     * @param Context $context
     * @param Filter $filter
     * @param CantoAutoReplaceDataCollectionFactory $collectionFactory
     * @param \DamConsultants\Cmcpro\Model\CantoAutoReplaceDataFactory $cantoFactory
     */
    public function __construct(
        Context $context,
        Filter $filter,
        CantoAutoReplaceDataCollectionFactory $collectionFactory,
        \DamConsultants\Cmcpro\Model\CantoAutoReplaceDataFactory $cantoFactory
    ) {
        $this->filter = $filter;
        $this->collectionFactory = $collectionFactory;
        $this->cantoFactory = $cantoFactory;
        parent::__construct($context);
    }
    /**
     * Execute
     *
     * @return $this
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
        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setPath('canto/index/replacecrongrid');
    }
}
