<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class ApiCantoMediaTable extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * Cmcpro Syc Data
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('api_response_media_data', 'id');
    }
}
