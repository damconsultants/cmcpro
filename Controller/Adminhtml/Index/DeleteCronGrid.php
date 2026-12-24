<?php
namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

class DeleteCronGrid extends \Magento\Backend\App\Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::sync';

    /**
     * @var \Magento\Framework\View\Result\PageFactory
     */
    protected $resultPageFactory = false;

    /**
     * DeleteCronGrid.
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Magento\Framework\View\Result\PageFactory $resultPageFactory
     */
    public function __construct(
        \Magento\Backend\App\Action\Context $context,
        \Magento\Framework\View\Result\PageFactory $resultPageFactory
    ) {
        parent::__construct($context);
        $this->resultPageFactory = $resultPageFactory;
    }
    /**
     * Execute
     *
     * @return $this
     */
    public function execute()
    {
        $resultPage = $this->resultPageFactory->create();
        $resultPage->getConfig()->getTitle()->prepend((__('Cmcpro Delete Cron Sync. Log')));

        return $resultPage;
    }
}
