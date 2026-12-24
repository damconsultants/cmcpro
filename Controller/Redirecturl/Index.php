<?php

/**
 * DamConsultants
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade this extension to newer
 * version in the future.
 *
 *  DamConsultants_Cmcpro
 */

namespace DamConsultants\Cmcpro\Controller\Redirecturl;

use Magento\Framework\App\Action\Action;
use Magento\Framework\Controller\Result\JsonFactory;

class Index extends Action
{
    /**
     * @var JsonFactory
     */
    protected $resultJsonFactory;

    /**
     * Index.
     * @param \Magento\Framework\App\Action\Context $context
     * @param JsonFactory $resultJsonFactory
     */
    public function __construct(
        \Magento\Framework\App\Action\Context $context,
        JsonFactory $resultJsonFactory
    ) {
        $this->resultJsonFactory = $resultJsonFactory;
        parent::__construct($context);
    }
    /**
     * Execute
     *
     * OAuth redirect target: expose only the whitelisted OAuth GET params.
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $res_array = [
            "status" => 1,
            "message" => "redirecturl",
            "code" => (string) $this->getRequest()->getParam('code', ''),
            "state" => (string) $this->getRequest()->getParam('state', '')
        ];
        return $this->resultJsonFactory->create()->setData($res_array);
    }
}
