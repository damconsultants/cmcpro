<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class MagentoSkuCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    
    /**
     * MagentoSkuCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\MagentoSku::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\MagentoSku::class
        );
    }
}
