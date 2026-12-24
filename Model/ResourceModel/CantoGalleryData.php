<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel;

class CantoGalleryData extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * Cmcpro Gallery Data
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init('canto_gallery_data', 'id');
    }
}
