<?php
/**
 * cmcpro
 *
 * @category    DamConsultants
 * @package     DamConsultants_Cmcpro
 */
namespace DamConsultants\Cmcpro\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\Escaper;

/**
 * Colours the Gallery Image Log "Status" cell so each outcome reads at a glance:
 * Failed = red, Added = green, Replaced = amber, Removed = grey. Previously the
 * status rendered as plain uncoloured text, inconsistent with the other grids
 * (so a "Failed" row did not stand out).
 *
 * Status values (see Model\Config\Source\GalleryStatus):
 *   0 Failed, 1 Added, 2 Replaced, 3 Removed.
 */
class GalleryStatusColor extends \Magento\Ui\Component\Listing\Columns\Column
{
    /**
     * @var Escaper
     */
    private $escaper;

    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param Escaper $escaper
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        Escaper $escaper,
        array $components = [],
        array $data = []
    ) {
        $this->escaper = $escaper;
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * @param array $dataSource
     * @return array
     */
    public function prepareDataSource(array $dataSource)
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }

        foreach ($dataSource['data']['items'] as &$item) {
            if (!isset($item['status'])) {
                continue;
            }
            $item['status'] = $this->renderBadge((string) $item['status']);
        }
        unset($item);

        return $dataSource;
    }

    /**
     * @param string $status
     * @return string
     */
    private function renderBadge($status)
    {
        switch ($status) {
            case '0':
                // Failed: red
                $label = __('Failed');
                $color = '#ed4f2e';
                $bg = '#feeee1';
                $border = '#ed4f2e';
                break;
            case '1':
                // Added: green
                $label = __('Added');
                $color = '#5b8116';
                $bg = '#d0e5a9';
                $border = '#5b8116';
                break;
            case '2':
                // Replaced: amber
                $label = __('Replaced');
                $color = '#8a6d1b';
                $bg = '#fdf0d5';
                $border = '#e3b85a';
                break;
            case '3':
                // Removed: grey
                $label = __('Removed');
                $color = '#6d6d6d';
                $bg = '#f0f0f0';
                $border = '#adadad';
                break;
            default:
                $label = ($status !== '') ? $status : __('Unknown');
                $color = '#6d6d6d';
                $bg = '#f0f0f0';
                $border = '#adadad';
                break;
        }

        return '<span style="color:' . $color . ';font-weight:bold;'
            . 'background:' . $bg . ' none repeat scroll 0 0;'
            . 'border:' . $border . ' 1px solid;display:block;line-height:19px;'
            . 'padding:0 5px;text-align:center;text-transform:uppercase;">'
            . $this->escaper->escapeHtml($label) . '</span>';
    }
}
