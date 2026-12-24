<?php

namespace DamConsultants\Cmcpro\Model\Config\Source;

class GalleryStatus implements \Magento\Framework\Data\OptionSourceInterface
{
    /**
     * To Option Array
     *
     * @return array
     */
    public function toOptionArray()
    {
        return [
            ['value' => 0, 'label' => __('Failed')],
            ['value' => 1, 'label' => __('Added')],
            ['value' => 2, 'label' => __('Replaced')],
            ['value' => 3, 'label' => __('Removed')]
        ];
    }
}
