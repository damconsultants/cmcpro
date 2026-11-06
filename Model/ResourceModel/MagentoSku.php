<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class MagentoSku extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * Cmcpro Syc Data
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('canto_update_sku', 'id');
    }
}
