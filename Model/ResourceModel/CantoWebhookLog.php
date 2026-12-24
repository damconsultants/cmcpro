<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class CantoWebhookLog extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * Cmcpro Webhook Log
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('canto_webhook_log', 'id');
    }
}
