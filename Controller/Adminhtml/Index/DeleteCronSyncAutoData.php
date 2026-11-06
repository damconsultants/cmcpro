<?php
namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;

class DeleteCronSyncAutoData extends Action
{
    /**
     * @var cantoSycDataFactory.
     *
     */
    public $cantoSycDataFactory;
    /**
     * Closed constructor.
     *
     * @param Context $context
     * @param DamConsultants\Cmcpro\Model\CantoAutoReplaceDataFactory $CantoSycDataFactory
     */
    public function __construct(
        Context $context,
        \DamConsultants\Cmcpro\Model\CantoAutoReplaceDataFactory $CantoSycDataFactory
    ) {
        $this->cantoSycDataFactory = $CantoSycDataFactory;
        parent::__construct($context);
    }
    /**
     * Execute
     */
    public function execute()
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        $id = $this->getRequest()->getParam('id');
        try {
            $syncModel = $this->cantoSycDataFactory->create();
            $syncModel->load($id);
            $syncModel->delete();
            $this->messageManager->addSuccessMessage(__('You deleted the sync data.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }
        return $resultRedirect->setPath('canto/index/replacecrongrid');
    }
    /**
     * Execute
     */
    public function _isAllowed()
    {
        return $this->_authorization->isAllowed('DamConsultants_Cmcpro::delete');
    }
}
