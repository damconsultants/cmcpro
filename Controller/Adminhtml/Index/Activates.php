<?php

namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use Magento\Backend\App\Action;
use Magento\Framework\Controller\Result\JsonFactory;

class Activates extends Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::activates';

    /**
     * @var \DamConsultants\Cmcpro\Helper\Data
     */
    protected $_helperData;

    /**
     * @var JsonFactory
     */
    protected $jsonFactory;

    /**
     * Constructor
     *
     * @param Action\Context $context
     * @param \DamConsultants\Cmcpro\Helper\Data $helperData
     * @param JsonFactory $jsonFactory
     */
    public function __construct(
        \Magento\Backend\App\Action\Context $context,
        \DamConsultants\Cmcpro\Helper\Data $helperData,
        JsonFactory $jsonFactory
    ) {
        $this->_helperData = $helperData;
        $this->jsonFactory = $jsonFactory;
        parent::__construct($context);
    }

    /**
     * Execute method to handle AJAX request
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->jsonFactory->create();
        $getlicenceKey = $this->_helperData->getLicenceKey();
        $decoded = json_decode((string) $getlicenceKey, true);
        if ($decoded === null) {
            $decoded = ['response' => (string) $getlicenceKey];
        }
        return $result->setData($decoded);
    }
}
