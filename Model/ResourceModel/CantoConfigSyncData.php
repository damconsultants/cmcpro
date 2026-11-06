<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class CantoConfigSyncData extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * Cmcpro Syc Data
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('canto_config_sync_data', 'id');
    }
}
