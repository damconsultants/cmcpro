<?php

namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MetaPropertyCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\DefaultMetaPropertyCollectionFactory;

class Submit extends \Magento\Backend\App\Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::import';

    /**
     * @var $_helperData
     */
    protected $_helperData;
    /**
     * @var $metaProperty
     */
    protected $metaProperty;
    /**
     * @var $metaPropertyCollectionFactory
     */
    protected $metaPropertyCollectionFactory;
    /**
     * @var $_defaultMetaPropertyCollectionFactory
     */
    protected $_defaultMetaPropertyCollectionFactory;
    /**
     * @var $resultPageFactory
     */
    protected $resultPageFactory;

    /**
     * Submit.
     * @param \Magento\Backend\App\Action\Context $context
     * @param \DamConsultants\Cmcpro\Helper\Data $helperData
     * @param \DamConsultants\Cmcpro\Model\MetaPropertyFactory $metaProperty
     * @param MetaPropertyCollectionFactory $metaPropertyCollectionFactory
     * @param DefaultMetaPropertyCollectionFactory $DefaultMetaPropertyCollectionFactory
     * @param \Magento\Framework\View\Result\PageFactory $resultPageFactory
     */
    public function __construct(
        \Magento\Backend\App\Action\Context $context,
        \DamConsultants\Cmcpro\Helper\Data $helperData,
        \DamConsultants\Cmcpro\Model\MetaPropertyFactory $metaProperty,
        MetaPropertyCollectionFactory $metaPropertyCollectionFactory,
        DefaultMetaPropertyCollectionFactory $DefaultMetaPropertyCollectionFactory,
        \Magento\Framework\View\Result\PageFactory $resultPageFactory
    ) {
        parent::__construct($context);
        $this->_helperData = $helperData;
        $this->metaProperty = $metaProperty;
        $this->metaPropertyCollectionFactory = $metaPropertyCollectionFactory;
        $this->_defaultMetaPropertyCollectionFactory = $DefaultMetaPropertyCollectionFactory;
        $this->resultPageFactory = $resultPageFactory;
    }
    /**
     * Execute
     *
     * @return $this
     */
    public function execute()
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        try {
            $properites_system_slug = $this->getRequest()->getParam('system_slug');
            $select_meta_tag = $this->getRequest()->getParam('select_meta_tag');

            if (!is_array($properites_system_slug) || !is_array($select_meta_tag)) {
                $this->messageManager->addErrorMessage(__('No metaproperty data submitted.'));
                return $resultRedirect->setPath('canto/index/metaproperty');
            }

            $collection = $this->metaPropertyCollectionFactory->create();
            $defaultCollection = $this->_defaultMetaPropertyCollectionFactory->create();

            $get_collection_data = $collection->getData();
            if (count($get_collection_data) > 0) {
                $connection = $collection->getResource()->getConnection();
                $tableName = $collection->getResource()->getMainTable();
                $connection->truncateTable($tableName);
            }
            foreach ($defaultCollection as $default) {
                foreach ($properites_system_slug as $key => $form_system_slug) {
                    if (isset($select_meta_tag[$key]) && $select_meta_tag[$key] == $default['canto_property_slug']) {
                        $model = $this->metaProperty->create();
                        $model->setData('property_name', $default['property_name']);
                        $model->setData('property_id', $default['property_id']);
                        $model->setData('canto_property_slug', $select_meta_tag[$key]);
                        $model->setData('system_slug', $form_system_slug);
                        $model->setData('system_name', $form_system_slug);
                        $model->save();
                    }
                }
            }
            $message = __('Submited MetaProperty...!');
            $this->messageManager->addSuccessMessage($message);
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('We can\'t submit your request, Please try again.'));
        }
        return $resultRedirect->setPath('canto/index/metaproperty');
    }
}
