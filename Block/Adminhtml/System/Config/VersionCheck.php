<?php

namespace DamConsultants\Cmcpro\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\ModuleListInterface;

class VersionCheck extends Field
{
    /**
     * @var Curl
     */
    protected $curl;
    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;
    /**
     * @var ModuleListInterface
     */
    protected $moduleList;

    /**
     * In-request cache of the latest version (false = not fetched yet)
     *
     * @var string|null|false
     */
    private $latestVersion = false;

    /**
     * Construct
     *
     * @return void
     */
    protected function _construct()
    {
        parent::_construct();
        $this->setTemplate('DamConsultants_Cmcpro::system/config/version_message.phtml');
    }

    /**
     * Constructor
     *
     * @param Curl $curl
     * @param ScopeConfigInterface $scopeConfig
     * @param \Magento\Backend\Block\Template\Context $context
     * @param ModuleListInterface $moduleList
     * @param array $data
     */
    public function __construct(
        Curl $curl,
        ScopeConfigInterface $scopeConfig,
        \Magento\Backend\Block\Template\Context $context,
        ModuleListInterface $moduleList,
        array $data = []
    ) {
        $this->curl = $curl;
        $this->scopeConfig = $scopeConfig;
        $this->moduleList = $moduleList;
        parent::__construct($context, $data);
    }

    /**
     * Get latest version
     *
     * @return mixed
     */
    public function getLatestVersion()
    {
        if ($this->latestVersion !== false) {
            return $this->latestVersion;
        }
        $repoUrl = 'https://api.github.com/repos/damconsultants/cmcpro/releases/latest';
        try {
            $this->curl->setOption(CURLOPT_RETURNTRANSFER, true);
            $this->curl->setOption(CURLOPT_USERAGENT, 'Magento2');
            $this->curl->setOption(CURLOPT_CONNECTTIMEOUT, 5);
            $this->curl->setOption(CURLOPT_TIMEOUT, 5);
            $this->curl->get($repoUrl);

            $response = $this->curl->getBody();

            if ($response) {
                $data = json_decode($response, true);
                $this->latestVersion = isset($data['tag_name']) ? ltrim($data['tag_name'], 'v') : null;
            } else {
                $this->latestVersion = null;
            }
        } catch (\Exception $e) {
            // On failure behave as if no update is available
            $this->latestVersion = $this->getCurrentVersion();
        }
        return $this->latestVersion;
    }

    /**
     * Render
     *
     * @param AbstractElement $element
     * @return mixed
     */
    public function render(AbstractElement $element)
    {
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();
        return parent::render($element);
    }

    /**
     * Get current version
     *
     * @return mixed
     */
    public function getCurrentVersion()
    {
        $moduleInfo = $this->moduleList->getOne('DamConsultants_Cmcpro');
        return $moduleInfo['setup_version'] ?? 'N/A';
    }

    /**
     * Is update available
     *
     * @return mixed
     */
    public function isUpdateAvailable()
    {
        $latest = $this->getLatestVersion();
       
        $current = $this->getCurrentVersion();
        return $latest && $current && version_compare($current, $latest, '<');
    }

    /**
     * Get change log url
     *
     * @return mixed
     */
    public function getChangeLogUrl()
    {
        return 'https://github.com/damconsultants/cmcpro/releases';
    }

    /**
     * Get element html
     *
     * @param AbstractElement $element
     * @return mixed
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        return $this->toHtml();
    }
}
