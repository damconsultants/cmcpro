<?php

namespace DamConsultants\Cmcpro\Model;

class CantoGalleryData extends \Magento\Framework\Model\AbstractModel
{
    /**
     * Cmcpro Gallery Data
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(\DamConsultants\Cmcpro\Model\ResourceModel\CantoGalleryData::class);
    }
}
