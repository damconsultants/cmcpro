<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class CantoConfigSyncDataCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    
    /**
     * CantoConfigSyncDataCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\CantoConfigSyncData::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\CantoConfigSyncData::class
        );
    }
}
