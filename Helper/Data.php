<?php

namespace DamConsultants\Cmcpro\Helper;

use \Magento\Framework\App\Helper\AbstractHelper;
use Magento\Store\Model\ScopeInterface;

class Data extends AbstractHelper
{
    /**
     * @var $storeScope
     */
    protected $storeScope;
    /**
     * @var $productrepository
     */
    protected $productrepository;
    /**
     * @var \Magento\Framework\Filesystem
     */
    protected $filesystem;
    /**
     * @var \Magento\Framework\App\Config\ScopeConfigInterface
     */
    protected $_scopeConfig;
    /**
     * @var $_curl
     */
    protected $_curl;
    /**
     * @var $by_redirecturl
     */
    public $by_redirecturl;
    /**
     * @var $cantoDomain
     */
    public $cantoDomain = "";
    /**
     * @var $cookieMetadataFactory
     */
    protected $cookieMetadataFactory;
    /**
     * @var $cookieManager
     */
    protected $cookieManager;
    /**
     * @var $_storeManager
     */
    protected $_storeManager;
    /**
     * @var $_bulk
     */
    protected $_bulk;
    /**
     * @var \Magento\Framework\Registry
     * @deprecated Registry is deprecated in Magento; use product repository instead
     * @see \Magento\Catalog\Api\ProductRepositoryInterface
     */
    protected $_registry;

    public const CANTO_DOMAIN = 'cantoconfig/canto_credential/cantodomain';
    public const LICENCE_TOKEN = 'cantoconfig/canto_credential/licenses_key';
    public const RADIO_BUTTON = 'cantoimageconfig/canto_image/selectimage';
    public const FETCH_CRON = 'cronimageconfig/configurable_cron/fetch_enable';
    public const AUTO_CRON = 'cronimageconfig/auto_add_canto/auto_enable';
    public const DELETE_CRON = 'cronimageconfig/delete_cron_canto/delete_enable';
    public const FETCH_PRODUCT_SKU_LIMIT = 'cronimageconfig/configurable_cron/fetch_product_sku_limt';
    public const AUTO_PRODUCT_SKU_LIMIT = 'cronimageconfig/auto_add_canto/auto_product_sku_limt';
    public const PRODUCT_SKU_LIMIT = 'cronimageconfig/set_limit_product_sku/product_sku_limt';
    public const API_CALLED = 'https://cantomagento.itabtechinfosys.com/';
    public const IFRAME_URL = 'https://trello.thedamconsultants.com/registration';

    /**
     * Data Helper
     * @param \Magento\Framework\Stdlib\Cookie\CookieMetadataFactory $cookieMetadataFactory
     * @param \Magento\Framework\Stdlib\CookieManagerInterface $cookieManager
     * @param \Magento\Framework\App\Helper\Context $context
     * @param \Magento\Catalog\Api\ProductRepositoryInterface $productrepository
     * @param \Magento\Framework\Filesystem $filesystem
     * @param \Magento\Framework\HTTP\Client\Curl $curl
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager
     * @param \Magento\Framework\Registry $registry
     * @param \Magento\ConfigurableProduct\Block\Adminhtml\Product\Steps\Bulk $bulk
     */
    public function __construct(
        \Magento\Framework\Stdlib\Cookie\CookieMetadataFactory $cookieMetadataFactory,
        \Magento\Framework\Stdlib\CookieManagerInterface $cookieManager,
        \Magento\Framework\App\Helper\Context $context,
        \Magento\Catalog\Api\ProductRepositoryInterface $productrepository,
        \Magento\Framework\Filesystem $filesystem,
        \Magento\Framework\HTTP\Client\Curl $curl,
        \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig,
        \Magento\Store\Model\StoreManagerInterface $storeManager,
        \Magento\Framework\Registry $registry,
        \Magento\ConfigurableProduct\Block\Adminhtml\Product\Steps\Bulk $bulk
    ) {
        $this->cookieMetadataFactory = $cookieMetadataFactory;
        $this->cookieManager = $cookieManager;
        $this->productrepository = $productrepository;
        $this->filesystem = $filesystem;
        $this->_scopeConfig = $context->getScopeConfig();
        $this->_storeManager = $storeManager;
        $this->_curl = $curl;
        $this->_bulk = $bulk;
        $this->_registry = $registry;
        parent::__construct($context);
    }
    /**
     * Get Bulk Image Roll
     *
     * @return $this
     */
    public function getBulkImageRoll()
    {
        return $this->_bulk->getMediaAttributes();
    }
    /**
     * Get Image Roll
     *
     * @return $this
     * @param string $currentProduct
     */
    public function getProduct($currentProduct)
    {
        return $this->_registry->registry($currentProduct);
    }
    /**
     * Get Product Id
     *
     * @return $this
     * @param string $productId
     */
    public function getProductById($productId)
    {

        return $this->productrepository->getById($productId);
    }
    
    /**
     * Get Store Config
     *
     * @return $this
     * @param string $storePath
     * @param string $storeId
     */
    public function getStoreConfig($storePath, $storeId = null)
    {
        return $this->_scopeConfig->getValue($storePath, ScopeInterface::SCOPE_STORE, $storeId);
    }
    /**
     * Get Cmcpro Domain
     *
     * @return $this
     */
    public function getCantoDomain()
    {
        return (string) $this->getStoreConfig(self::CANTO_DOMAIN);
    }
    /**
     * Get Delete Cron
     *
     * @param string $path
     * @return $this
     */
    public function getDeleteCron($path)
    {
        return (string) $this->getStoreConfig($path);
    }
    /**
     * Get Licence Token
     *
     * @return $this
     */
    public function getLicenceToken()
    {
        return (string) $this->getStoreConfig(self::LICENCE_TOKEN);
    }
    /**
     * Cmcpro Image Config
     *
     * @return $this
     */
    public function cantoimageconfig()
    {
        return (bool) $this->getStoreConfig(self::RADIO_BUTTON);
    }
    /**
     * Get Product Sku Limit Config
     *
     * @return $this
     */
    /*public function getProductSkuLimitConfig()
    {
        return (string) $this->getStoreConfig(self::PRODUCT_SKU_LIMIT);
    }*/
    /**
     * Get Product Sku Limit Config
     *
     * @return $this
     */
    public function getAutoProductSkuLimitConfig()
    {
        return (string) $this->getStoreConfig(self::AUTO_PRODUCT_SKU_LIMIT);
    }
    /**
     * Get Product Sku Limit Config
     *
     * @return $this
     */
    public function getFetchProductSkuLimitConfig()
    {
        return (string) $this->getStoreConfig(self::FETCH_PRODUCT_SKU_LIMIT);
    }
    /**
     * Get Cmcpro Dom
     *
     * @return $this
     */
    public function getCantoDom()
    {
        return (string) $this->getStoreConfig(self::CANTO_DOMAIN);
    }
    /**
     * Get Iframe Url
     *
     * @return $this
     */
    public function getIframeUrl()
    {
        return self::IFRAME_URL;
    }
    /**
     * Get Fetch cron enable
     *
     * @return $this
     */
    public function getFetchCronEnable()
    {
        return $this->getStoreConfig(self::FETCH_CRON);
    }
    /**
     * Get Auto cron enable
     *
     * @return $this
     */
    public function getAutoCronEnable()
    {
        return $this->getStoreConfig(self::AUTO_CRON);
    }
    /**
     * Get Auto cron enable
     *
     * @return $this
     */
    public function getDeleteCronEnable()
    {
        return $this->getStoreConfig(self::DELETE_CRON);
    }
    /**
     * Get Load Credential
     *
     * @return $this
     */
    public function getLoadCredential()
    {

        $this->cantoDomain = $this->getCantoDom();
        $this->by_redirecturl = $this->getRedirecturl();
        if (!empty($this->cantoDomain) && !empty($this->getLicenceToken()) && !empty($this->by_redirecturl)) {
            return 1;
        } else {
            return "Cmcpro authentication failed | Please check your credential";
        }
    }
    /**
     * Get Redirecturl
     *
     * @return $this
     */
    public function getRedirecturl()
    {
        return (string) $this->getbaseurl() . "canto/redirecturl";
    }

    /**
     * Get baseurl
     *
     * @return $this
     */
    public function getbaseurl()
    {
        $url = $this->_storeManager->getStore()->getBaseUrl();
        return $url;
    }
    /**
     * Get Config
     *
     * @return $this
     * @param string $path
     */
    public function getConfig($path)
    {
        return $this->_scopeConfig->getValue($path, \Magento\Store\Model\ScopeInterface::SCOPE_STORE);
    }
    /**
     * Get CheckCanto
     *
     * @return $this
     */
    public function getCheckCanto()
    {
        $fields = [
            'base_url' => $this->_storeManager->getStore()->getBaseUrl(),
            'licence_token' => $this->getLicenceToken()
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);

        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'check-license');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'check-license', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
    /**
     * Get DerivativesImage
     *
     * @return $this
     * @param array $canto_auth
     */
    public function getDerivativesImage($canto_auth)
    {

        $fields = [
            'canto_domain' => $canto_auth['cantoDomain'],
            'redirectUri' => $canto_auth['redirectUri'],
            'databaseId' => $canto_auth['og_media_ids'],
            'daatasetType' => $canto_auth['dataset_types'],
            'base_url' => $this->_storeManager->getStore()->getBaseUrl(),
            'licence_token' => $this->getLicenceToken(),
            'canto_metaproperty_collection' => $canto_auth['collection_data_value']
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);

        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'magento-derivatives');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'magento-derivatives', $jsonData);

        $response = $this->_curl->getBody();
        
        return $response;
    }
    /**
     * Get LicenceKey
     *
     * @return $this
     */
    public function getLicenceKey()
    {
        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl()
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);

        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'canto-get-license-key');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'canto-get-license-key', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
    /**
     * Get CantoChangemetadataAssets
     *
     * @return $this
     * @param string $product_url
     * @param string $url_data
     */
    public function getCantoChangemetadataAssets($product_url, $url_data)
    {

        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl(),
            'canto_domain' => $this->getCantoDom(),
            'licence_token' => $this->getLicenceToken(),
            'product_url' => $product_url,
            'canto_multi_img' => $url_data
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);

        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'change-metadata-magento');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'change-metadata-magento', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
    /**
     * Get CantoChangemetadataAssetsDoc
     *
     * @return $this
     * @param string $product_url
     * @param string $url_data
     */
    public function getCantoChangemetadataAssetsDoc($product_url, $url_data)
    {

        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl(),
            'canto_domain' => $this->getCantoDom(),
            'licence_token' => $this->getLicenceToken(),
            'product_url' => $product_url,
            'canto_multi_img' => $url_data
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);

        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'change-metadata-magento-doc');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'change-metadata-magento-doc', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
    /**
     * Get CantoChangemetadataAssetsVideo
     *
     * @return $this
     * @param string $product_url
     * @param string $url_data
     */
    public function getCantoChangemetadataAssetsVideo($product_url, $url_data)
    {

        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl(),
            'canto_domain' => $this->getCantoDom(),
            'licence_token' => $this->getLicenceToken(),
            'product_url' => $product_url,
            'canto_multi_img' => $url_data
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);

        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'change-metadata-magento-video');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'change-metadata-magento-video', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
    /**
     * Get CantoDataCmsPage
     *
     * @return $this
     * @param string $CMSPageURL
     * @param string $url_data
     */
    public function getCantoDataCmsPage($CMSPageURL, $url_data)
    {

        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl(),
            'canto_domain' => $this->getCantoDom(),
            'licence_token' => $this->getLicenceToken(),
            'cmspage_url' => $CMSPageURL,
            'canto_multi_img' => $url_data
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);

        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'change-metadata-magento-cms-page');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'change-metadata-magento-cms-page', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
    /**
     * Get CantoMetaProperites
     *
     * @return $this
     */
    public function getCantoMetaProperites()
    {
        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl(),
            'canto_domain' => $this->getCantoDom(),
            'licence_token' => $this->getLicenceToken()
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);
        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'get_canto_meta_properites');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'get_canto_meta_properites', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
    /**
     * Get ImageSyncWithProperties
     *
     * @return $this
     * @param string $sku_id
     * @param string $property_id
     * @param string $collection_data_value
     */
    public function getImageSyncWithProperties($sku_id, $property_id, $collection_data_value)
    {
        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl(),
            'canto_domain' => $this->getCantoDom(),
            'licence_token' => $this->getLicenceToken(),
            'sku_id' => $sku_id,
            'property_id' => $property_id,
            'canto_metaproperty_collection' => $collection_data_value
        ];

        $jsonData = '{}';
        $fields = json_encode($fields);
        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'get-assets-detail');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'get-assets-detail', $jsonData);

        $response = $this->_curl->getBody();
        //echo "<pre>"; print_r($response); exit;
        return $response;
    }
    /**
     * Get DataRemoveForMagento
     *
     * @return $this
     * @param string $sku_id
     * @param string $media_Id
     * @param string $metaProperty_id
     */
    public function getDataRemoveForMagento($sku_id, $media_Id, $metaProperty_id)
    {
        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl(),
            'canto_domain' => $this->getCantoDom(),
            'licence_token' => $this->getLicenceToken(),
            'sku_id' => $sku_id,
            'media_id' => $media_Id,
            'property_id' => $metaProperty_id
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);

        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'sku-data-remove-for-magento');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'sku-data-remove-for-magento', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
    /**
     * Get DataRemoveForMagento
     *
     * @return $this
     * @param string $sku_id
     * @param string $media_Id
     * @param string $metaProperty_id
     */
    public function getAddedCompactviewSkuFromCanto($sku_id, $media_Id, $metaProperty_id)
    {
        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl(),
            'canto_domain' => $this->getCantoDom(),
            'licence_token' => $this->getLicenceToken(),
            'sku_id' => $sku_id,
            'media_id' => $media_Id,
            'property_id' => $metaProperty_id
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);

        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'added-compactview-sku-from-canto');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'added-compactview-sku-from-canto', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }

    /**
     * Get DataRemoveForMagento
     *
     * @return $this
     * @param string $product_sku_key
     * @param string $metaProperty_Collections
     * @param string $image
     */
    public function getUpdateCantoImageRoleAndAltText($product_sku_key, $metaProperty_Collections, $image)
    {
        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl(),
            'canto_domain' => $this->getCantoDom(),
            'licence_token' => $this->getLicenceToken(),
            'sku_id' => $product_sku_key,
            'metaProperty_Collections' => $metaProperty_Collections,
            'canto_changes_details' => $image
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);

        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'update-cantoImageRole-and-altText');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'update-cantoImageRole-and-altText', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
    /**
     * Change Cmcpro Assets Details
     *
     * @param array $canto_auth
     * @return $this
     */
    public function changeCantoAssetsDetails($canto_auth)
    {
        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl(),
            'canto_domain' => $canto_auth['cantoDomain'],
            'new_value_obj' => $canto_auth['new_value_obj'],
            'base_url' => $this->_storeManager->getStore()->getBaseUrl(),
            'licence_token' => $this->getLicenceToken(),
            'canto_metaproperty_collection' => $canto_auth['collection_data_value']
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);
        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'sync-assets-details');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'sync-assets-details', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
    /**
     * Change Popup Cmcpro Assets Details
     *
     * @param array $canto_auth
     * @return $this
     */
    public function changePopupCantoAssetsDetails($canto_auth)
    {
        $getBaseUrl = $this->_storeManager->getStore()->getBaseUrl();
        $fields = [
            'domain_name' => $getBaseUrl,
            'canto_domain' => $canto_auth['cantoDomain'],
            'new_value_obj' => $canto_auth['new_value_obj'],
            'base_url' => $getBaseUrl,
            'licence_token' => $this->getLicenceToken(),
            'canto_metaproperty_collection' => $canto_auth['collection_data_value']
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);
        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'sync-popup-assets-details');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'sync-popup-assets-details', $jsonData);

        $response = $this->_curl->getBody();
       
        return $response;
    }
    /**
     * Remove Role DAM
     *
     * @param array $canto_auth
     * @return $this
     */
    public function removeSkuOrRoleDAM($canto_auth)
    {
        $getBaseUrl = $this->_storeManager->getStore()->getBaseUrl();
        $fields = [
            'domain_name' => $getBaseUrl,
            'canto_domain' => $canto_auth['cantoDomain'],
            'new_value_obj' => $canto_auth['changes_details'],
            'base_url' => $getBaseUrl,
            'licence_token' => $this->getLicenceToken(),
            'canto_metaproperty_collection' => $canto_auth['collection_data_value']
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);
        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'remove-sku-role-from-dam');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'remove-sku-role-from-dam', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
    /**
     * Remove Role DAM
     *
     * @param array $canto_auth
     * @return $this
     */
    public function getCheckCantoSideDeleteData($canto_auth)
    {
        $getBaseUrl = $this->_storeManager->getStore()->getBaseUrl();
        $fields = [
            'domain_name' => $this->_storeManager->getStore()->getBaseUrl(),
            'canto_domain' => $this->getCantoDom(),
            'licence_token' => $this->getLicenceToken(),
            'base_url' => $getBaseUrl,
            'last_cron_time' => $canto_auth['last_cron_time']
        ];
        $jsonData = '{}';
        $fields = json_encode($fields);
        $this->_curl->setOption(CURLOPT_URL, self::API_CALLED . 'remove-assets-deleted-data-from-dam');
        $this->_curl->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->_curl->setOption(CURLOPT_TIMEOUT, 30);
        $this->_curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        $this->_curl->setOption(CURLOPT_ENCODING, '');
        $this->_curl->setOption(CURLOPT_MAXREDIRS, 10);
        $this->_curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->_curl->setOption(CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->_curl->setOption(CURLOPT_POSTFIELDS, $fields);

        $this->_curl->addHeader("Content-Type", "application/json");

        $this->_curl->post(self::API_CALLED . 'remove-assets-deleted-data-from-dam', $jsonData);

        $response = $this->_curl->getBody();
        return $response;
    }
}
