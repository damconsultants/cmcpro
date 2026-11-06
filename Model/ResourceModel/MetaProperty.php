<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class MetaProperty extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * MetaProperty
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('canto_metaproperty', 'id');
    }
}
