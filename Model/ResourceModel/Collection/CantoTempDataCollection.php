<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class CantoTempDataCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    
    /**
     * CantoConfigSyncDataCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\CantoTempData::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\CantoTempData::class
        );
    }
}
