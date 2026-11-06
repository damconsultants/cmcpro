<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class ApiCantoMediaTableCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    
    /**
     * CantoConfigSyncDataCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\ApiCantoMediaTable::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\ApiCantoMediaTable::class
        );
    }
}
