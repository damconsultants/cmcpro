<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class DefaultMetaProperty extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * MetaProperty
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('canto_default_metaproperty', 'id');
    }
}
