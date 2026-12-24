<?php

namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\ResultFactory;
use Magento\Ui\Component\MassAction\Filter;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoGalleryDataCollectionFactory;

class MassDeleteGalleryData extends Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::delete';

    /**
     * @var $collectionFactory
     */
    protected $collectionFactory;
    /**
     * @var $filter
     */
    protected $filter;

    /**
     * Mass Delete
     *
     * @param Context $context
     * @param Filter $filter
     * @param CantoGalleryDataCollectionFactory $collectionFactory
     */
    public function __construct(
        Context $context,
        Filter $filter,
        CantoGalleryDataCollectionFactory $collectionFactory
    ) {
        $this->filter = $filter;
        $this->collectionFactory = $collectionFactory;
        parent::__construct($context);
    }

    /**
     * Execute
     */
    public function execute()
    {
        try {
            $collection = $this->filter->getCollection($this->collectionFactory->create());
            $count = $collection->getSize();
            $collection->walk('delete');
            $this->messageManager->addSuccessMessage(__('A total of %1 data(s) have been deleted.', $count));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }
        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setPath('canto/index/gallery');
    }
}
