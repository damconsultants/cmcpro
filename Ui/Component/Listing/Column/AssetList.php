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

/**
 * Renders a comma-separated list of Canto asset URLs as a compact, readable cell:
 * an asset count plus a fixed-height scrollable list, instead of a raw wall of
 * URLs that stretches the column and pushes the other columns off-screen.
 *
 * Generic: works for any column whose raw value is a comma-separated URL string
 * (Synchronization Data, Cmcpro Products Data, Replace Data). Requires the column
 * to use bodyTmpl "ui/grid/cells/html".
 */
class AssetList extends \Magento\Ui\Component\Listing\Columns\Column
{
    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * Build the compact HTML cell for each row.
     *
     * @param array $dataSource
     * @return array
     */
    public function prepareDataSource(array $dataSource)
    {
        $fieldName = $this->getData('name');
        if (empty($fieldName) || !isset($dataSource['data']['items'])) {
            return $dataSource;
        }

        foreach ($dataSource['data']['items'] as &$item) {
            if (!isset($item[$fieldName]) || $item[$fieldName] === '' || $item[$fieldName] === null) {
                continue;
            }
            $item[$fieldName] = $this->renderAssets((string) $item[$fieldName]);
        }
        unset($item);

        return $dataSource;
    }

    /**
     * Turn the raw comma-separated URL string into safe, compact HTML.
     *
     * @param string $raw
     * @return string
     */
    private function renderAssets($raw)
    {
        $raw = trim($raw);

        // Non-URL messages (e.g. "No data found") are shown as-is, escaped.
        if (strpos($raw, 'http') !== 0) {
            return '<span>' . $this->escape($raw) . '</span>';
        }

        $urls = array_values(array_filter(array_map('trim', explode(',', $raw)), 'strlen'));
        $count = count($urls);
        if ($count === 0) {
            return '';
        }

        $rows = '';
        foreach ($urls as $i => $url) {
            $rows .= '<div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;'
                . 'font-size:11px;line-height:1.5;" title="' . $this->escape($url) . '">'
                . ($i + 1) . '. ' . $this->escape($url) . '</div>';
        }

        $label = $count . ' ' . ($count === 1 ? 'asset' : 'assets');

        return '<div style="max-width:420px;">'
            . '<strong style="display:inline-block;margin-bottom:3px;">' . $label . '</strong>'
            . '<div style="max-height:66px;overflow:auto;border:1px solid #e3e3e3;'
            . 'border-radius:3px;padding:4px 6px;background:#fafafa;">' . $rows . '</div>'
            . '</div>';
    }

    /**
     * HTML-escape DAM-sourced text (URLs/messages are untrusted).
     *
     * @param string $value
     * @return string
     */
    private function escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
