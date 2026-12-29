<?php

namespace DamConsultants\Cmcpro\Block\Adminhtml\System\Config;

use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Renderer\RendererInterface;
use Magento\Framework\View\Element\Template;

class Version extends Template implements RendererInterface
{
    /**
     * @var \Magento\Framework\Module\PackageInfo
     */
    private $packageInfo;

    /**
     * @var \Magento\Framework\Escaper
     */
    private $escaper;

    /**
     * Constructor
     *
     * @param Template\Context $context
     * @param \Magento\Framework\Module\PackageInfo $packageInfo
     * @param \Magento\Framework\Escaper $escaper
     * @param array $data
     */
    public function __construct(
        Template\Context $context,
        \Magento\Framework\Module\PackageInfo $packageInfo,
        \Magento\Framework\Escaper $escaper,
        array $data = []
    ) {
        $this->packageInfo = $packageInfo;
        $this->escaper = $escaper;
        parent::__construct($context, $data);
    }

    /**
     * Render
     *
     * @param AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element)
    {
        /**$version = 1.0.3 */
        $version = $this->packageInfo->getVersion('DamConsultants_Cmcpro');
        return '<div><strong>'
            . $this->escaper->escapeHtml(__('Version: %1', $version))
            . '</strong></div>';
    }
}
