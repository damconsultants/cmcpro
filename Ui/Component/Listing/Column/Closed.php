<?php
/**
 * cmcpro
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the ecomteck.com license that is
 * available through the world-wide-web at this URL:
 * https://canto .com/
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade this extension to newer
 * version in the future.
 *
 * @category    DamConsultants
 * @package     DamConsultants_Cmcpro
 */
namespace DamConsultants\Cmcpro\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Store\Model\StoreManagerInterface;

class Closed extends \Magento\Ui\Component\Listing\Columns\Column
{
    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var \Magento\Framework\Escaper
     */
    protected $escaper;

    /**
     * Closed constructor.
     *
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param StoreManagerInterface $storeManager
     * @param \Magento\Framework\Escaper $escaper
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        StoreManagerInterface $storeManager,
        \Magento\Framework\Escaper $escaper,
        array $components = [],
        array $data = []
    ) {
        $this->storeManager = $storeManager;
        $this->escaper = $escaper;
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * PrepareDataSource
     *
     * @param array $dataSource
     * @return array
     */
    public function prepareDataSource(array $dataSource)
    {
        if (isset($dataSource['data']['items'])) {
            foreach ($dataSource['data']['items'] as &$item) {
                
                if ($item) {
                    $lable = $item['lable'] ?? null;
                    if ($lable == 1) {
                        // Success: green
                        $color = 'green';
                        $b_ground = '#d0e5a9 none repeat scroll 0 0';
                        $border_color = ' #5b8116 1px solid';
                        $label_text = __('SUCCESS');
                    } elseif ($lable == 2) {
                        // Re-sync: grey/notice, not an error
                        $color = '#6d6d6d';
                        $b_ground = '#f0f0f0 none repeat scroll 0 0';
                        $border_color = '#adadad 1px solid';
                        $label_text = __('RE-SYNC');
                    } else {
                        // Error: red
                        $color = 'red';
                        $b_ground = '#feeee1 none repeat scroll 0 0';
                        $border_color = '#ed4f2e 1px solid';
                        $label_text = __('ERROR');
                    }
                    $button_style = '<span style="color:'.$color.';
                        font-weight:bold; background:'.$b_ground.';
                        border:'.$border_color.';
                        display: block;line-height: 19px;
                        padding: 0 5px; text-align: center;
                        text-transform: uppercase;">';
                    $button_style .= $this->escaper->escapeHtml($label_text);
                    $button_style .= '</span>';
                    $item['lable'] = $button_style;
                }
            }
        }
        return $dataSource;
    }
}
