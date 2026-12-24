<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class CantoWebhookLogCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    /**
     * CantoWebhookLogCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\CantoWebhookLog::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\CantoWebhookLog::class
        );
    }
}
