<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class CantoTempDocData extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * Cmcpro Syc Data
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('canto_temp_doc_data', 'id');
    }
}
