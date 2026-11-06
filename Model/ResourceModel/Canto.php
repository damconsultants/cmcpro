<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class Canto extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * Cmcpro
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('canto_data_product', 'canto_id');
    }
}
