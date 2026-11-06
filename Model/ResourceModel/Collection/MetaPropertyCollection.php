<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class MetaPropertyCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    /**
     * MetaPropertyCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\MetaProperty::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\MetaProperty::class
        );
    }
}
