<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class CantoMediaTableCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    
    /**
     * CantoConfigSyncDataCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\CantoMediaTable::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\CantoMediaTable::class
        );
    }
}
