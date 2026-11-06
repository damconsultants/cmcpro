<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class CantoSycData extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * Cmcpro Syc Data
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('canto_cron_data', 'id');
    }
}
