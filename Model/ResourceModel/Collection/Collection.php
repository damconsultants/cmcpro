<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class Collection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    /**
     * Collection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\Canto::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\Canto::class
        );
    }
}
