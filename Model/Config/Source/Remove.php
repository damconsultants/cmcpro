<?php
/**
 * DamConsultants
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the ecomteck.com license that is
 * available through the world-wide-web at this URL:
 *
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade this extension to newer
 * version in the future.
 *
 * @category    DamConsultants
 * @package     DamConsultants_Cmcpro
 */
namespace DamConsultants\Cmcpro\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Remove implements OptionSourceInterface
{
    /**
     * To Array
     *
     * @return $this
     */
    public function toOptionArray()
    {
        
        return [
            [
                'value' => 0,
                'label' => __('No data'),
            ],
            [
                'value' => 1,
                'label' => __('Import into magento'),
            ],
            [
                'value' => 2,
                'label' => __('Change on Cmcpro'),
            ]
        ];
    }
}
