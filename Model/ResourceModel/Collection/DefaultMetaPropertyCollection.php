<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class DefaultMetaPropertyCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    /**
     * MetaPropertyCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\DefaultMetaProperty::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\DefaultMetaProperty::class
        );
    }
}
