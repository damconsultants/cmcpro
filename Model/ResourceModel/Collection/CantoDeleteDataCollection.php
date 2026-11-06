<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class CantoDeleteDataCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    
    /**
     * CantoConfigSyncDataCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\CantoDeleteData::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\CantoDeleteData::class
        );
    }
}
