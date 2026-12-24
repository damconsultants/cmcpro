<?php

namespace DamConsultants\Cmcpro\Model\ResourceModel\Collection;

class CantoGalleryDataCollection extends \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection
{
    /**
     * CantoGalleryDataCollection
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(
            \DamConsultants\Cmcpro\Model\CantoGalleryData::class,
            \DamConsultants\Cmcpro\Model\ResourceModel\CantoGalleryData::class
        );
    }
}
