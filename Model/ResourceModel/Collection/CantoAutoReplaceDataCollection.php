<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class CantoAutoReplaceDataCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    
    /**
     * CantoConfigSyncDataCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\CantoAutoReplaceData::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\CantoAutoReplaceData::class
        );
    }
}
