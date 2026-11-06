<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class CantoAutoReplaceData extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * Cmcpro Syc Data
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('canto_cron_replace_data', 'id');
    }
}
