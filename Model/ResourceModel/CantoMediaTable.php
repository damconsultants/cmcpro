<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class CantoMediaTable extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * Cmcpro Syc Data
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('media_data', 'id');
    }
}
