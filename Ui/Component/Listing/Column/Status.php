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

class Status extends \Magento\Ui\Component\Listing\Columns\Column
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
                    $rawStatus = isset($item['status']) ? strtolower(trim((string)$item['status'])) : '';

                    // Map each status to a semantic style. Previously the logic was
                    // binary (pending => red, everything else => green), which wrongly
                    // painted "failed" green. Now failed/error are red, success green,
                    // and pending a neutral "waiting" amber.
                    if (in_array($rawStatus, ['failed', 'error', 'fail'], true)) {
                        // Error: red
                        $color = '#ed4f2e';
                        $b_ground = '#feeee1 none repeat scroll 0 0';
                        $border_color = '#ed4f2e 1px solid';
                        $label_text = __('Failed');
                    } elseif (in_array($rawStatus, ['success', 'complete', 'completed', 'done'], true)) {
                        // Success: green
                        $color = '#5b8116';
                        $b_ground = '#d0e5a9 none repeat scroll 0 0';
                        $border_color = '#5b8116 1px solid';
                        $label_text = ($rawStatus !== '') ? ucfirst($rawStatus) : __('Completed');
                    } elseif ($rawStatus === 'pending' || $rawStatus === '') {
                        // Pending / queued: amber notice (not an error, not done)
                        $color = '#8a6d1b';
                        $b_ground = '#fdf0d5 none repeat scroll 0 0';
                        $border_color = '#e3b85a 1px solid';
                        $label_text = __('Pending');
                    } else {
                        // Unknown status: neutral grey
                        $color = '#6d6d6d';
                        $b_ground = '#f0f0f0 none repeat scroll 0 0';
                        $border_color = '#adadad 1px solid';
                        $label_text = ucfirst($rawStatus);
                    }

                    $button_style = '<span style="color:'.$color.';
                        font-weight:bold; background:'.$b_ground.';
                        border:'.$border_color.';
                        display: block;line-height: 19px;
                        padding: 0 5px; text-align: center;
                        text-transform: uppercase;">';
                    $button_style .= $this->escaper->escapeHtml($label_text);
                    $button_style .= '</span>';
                    $item['status'] = $button_style;
                }
            }
        }
        return $dataSource;
    }
}
