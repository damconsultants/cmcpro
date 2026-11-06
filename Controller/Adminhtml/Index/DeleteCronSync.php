<?php
namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;

class DeleteCronSync extends Action
{
    /**
     * @var cantodelete.
     *
     */
    public $cantodelete;
    /**
     * DeleteCronSync
     * @param Context $context
     * @param DamConsultants\Cmcpro\Model\CantoDeleteDataFactory $CantoSycDataFactory
     */
    public function __construct(
        Context $context,
        \DamConsultants\Cmcpro\Model\CantoDeleteDataFactory $CantoSycDataFactory
    ) {
        $this->cantodelete = $CantoSycDataFactory;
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
            $syncModel = $this->cantodelete->create();
            $syncModel->load($id);
            $syncModel->delete();
            $this->messageManager->addSuccessMessage(__('You deleted the data.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }
        return $resultRedirect->setPath('canto/index/deletecrongrid');
    }
    /**
     * Execute
     */
    public function _isAllowed()
    {
        return $this->_authorization->isAllowed('DamConsultants_Cmcpro::delete');
    }
}
