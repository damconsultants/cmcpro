<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class CantoSycDataCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    
    /**
     * CantoSycDataCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\CantoSycData::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\CantoSycData::class
        );
    }
}
