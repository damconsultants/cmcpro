<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class CantoTempDocDataCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    
    /**
     * CantoConfigSyncDataCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\CantoTempDocData::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\CantoTempDocData::class
        );
    }
}
