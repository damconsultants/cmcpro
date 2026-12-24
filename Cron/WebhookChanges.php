<?php
/**
 * DamConsultants_Cmcpro
 *
 * Pulls Cmcpro (Canto) asset-change events from the vendor Webhook API and
 * re-syncs the affected product SKUs. The vendor receives Canto's webhooks and
 * queues them; this cron polls that queue (cursor-paginated), syncs each matched
 * SKU, acknowledges the processed events, and records a row per event in
 * canto_webhook_log. Configure the Webhook API Domain + Authorization Key under
 * Cmcpro Configuration, and enable/schedule it under Cron Image Config.
 */

namespace DamConsultants\Cmcpro\Cron;

use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoMediaTableCollectionFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MetaPropertyCollectionFactory;
use Magento\Catalog\Model\Product\Action as ProductAction;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\HTTP\Client\CurlFactory;
use DamConsultants\Cmcpro\Model\DownloadGuard;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class WebhookChanges
{
    public const XML_PATH_DOMAIN = 'cantowebhook/webhook_credential/webhook_api_domain';
    public const XML_PATH_KEY = 'cantowebhook/webhook_credential/webhook_authorization_key';
    public const XML_PATH_ENABLE = 'cantowebhook/webhook_cron/webhook_enable';
    public const XML_PATH_LIMIT = 'cantowebhook/webhook_cron/webhook_limit';
    public const LOG_TABLE = 'canto_webhook_log';
    public const PAGE_LIMIT = 10;
    public const MAX_PAGES = 20;

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var EncryptorInterface
     */
    protected $encryptor;

    /**
     * @var CurlFactory
     */
    protected $curlFactory;

    /**
     * @var CantoMediaTableCollectionFactory
     */
    protected $cantoMediaTableCollectionFactory;

    /**
     * @var ResourceConnection
     */
    protected $resource;

    /**
     * @var ProductResource
     */
    protected $productResource;

    /**
     * @var ProductAction
     */
    protected $productAction;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var UpdateAllSku
     */
    protected $updateAllSku;

    /**
     * @var \DamConsultants\Cmcpro\Helper\Data
     */
    protected $datahelper;

    /**
     * @var MetaPropertyCollectionFactory
     */
    protected $metaPropertyCollectionFactory;

    /**
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * @var string
     */
    protected $domain;

    /**
     * @var string
     */
    protected $authorization;

    /**
     * @var array
     */
    protected $metaProperties = [];

    /**
     * @var array
     */
    protected $syncedSkus = [];

    /**
     * @var string
     */
    protected $ackResponse = '';

    /**
     * @var int
     */
    protected $limit = self::PAGE_LIMIT;

    /**
     * @var DownloadGuard
     */
    protected $downloadGuard;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     * @param CurlFactory $curlFactory
     * @param CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory
     * @param ResourceConnection $resource
     * @param ProductResource $productResource
     * @param ProductAction $productAction
     * @param StoreManagerInterface $storeManager
     * @param UpdateAllSku $updateAllSku
     * @param \DamConsultants\Cmcpro\Helper\Data $datahelper
     * @param MetaPropertyCollectionFactory $metaPropertyCollectionFactory
     * @param LoggerInterface $logger
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        EncryptorInterface $encryptor,
        CurlFactory $curlFactory,
        CantoMediaTableCollectionFactory $cantoMediaTableCollectionFactory,
        ResourceConnection $resource,
        ProductResource $productResource,
        ProductAction $productAction,
        StoreManagerInterface $storeManager,
        UpdateAllSku $updateAllSku,
        \DamConsultants\Cmcpro\Helper\Data $datahelper,
        MetaPropertyCollectionFactory $metaPropertyCollectionFactory,
        LoggerInterface $logger,
        DownloadGuard $downloadGuard
    ) {
        $this->downloadGuard = $downloadGuard;
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
        $this->curlFactory = $curlFactory;
        $this->cantoMediaTableCollectionFactory = $cantoMediaTableCollectionFactory;
        $this->resource = $resource;
        $this->productResource = $productResource;
        $this->productAction = $productAction;
        $this->storeManager = $storeManager;
        $this->updateAllSku = $updateAllSku;
        $this->datahelper = $datahelper;
        $this->metaPropertyCollectionFactory = $metaPropertyCollectionFactory;
        $this->logger = $logger;
    }

    /**
     * Execute
     *
     * @return void
     */
    public function execute()
    {
        if (!$this->scopeConfig->isSetFlag(self::XML_PATH_ENABLE)) {
            return;
        }
        $limit = (int)$this->scopeConfig->getValue(self::XML_PATH_LIMIT);
        $this->limit = $limit > 0 ? $limit : self::PAGE_LIMIT;

        $domain = trim((string)$this->scopeConfig->getValue(self::XML_PATH_DOMAIN));
        $key = trim((string)$this->encryptor->decrypt((string)$this->scopeConfig->getValue(self::XML_PATH_KEY)));
        if ($domain === '' || $key === '') {
            return;
        }
        if (!preg_match('#^https?://#i', $domain)) {
            $domain = 'https://' . $domain;
        }
        $this->domain = rtrim($domain, '/');
        $this->authorization = stripos($key, 'Bearer ') === 0 ? $key : 'Bearer ' . $key;

        $this->metaProperties = $this->updateAllSku->getMetaPropertiesCollection(
            $this->metaPropertyCollectionFactory->create()->getData()
        );
        $this->syncedSkus = [];

        $currentStore = $this->storeManager->getStore()->getId();
        $this->storeManager->setCurrentStore(Store::DEFAULT_STORE_ID);
        try {
            $cursor = null;
            $page = 0;
            do {
                $changes = $this->getChanges($cursor);
                if ($changes === null) {
                    break;
                }
                if (!empty($changes['data']) && is_array($changes['data'])) {
                    $this->processChanges($changes['data']);
                }
                $cursor = $changes['nextCursor'] ?? null;
                $page++;
            } while (!empty($changes['hasMore']) && !empty($cursor) && $page < self::MAX_PAGES);
        } catch (\Exception $e) {
            $this->logger->error('Cmcpro webhook changes cron failed: ' . $e->getMessage());
        } finally {
            $this->storeManager->setCurrentStore($currentStore);
        }
    }

    /**
     * Get Changes
     *
     * @param string|null $cursor
     * @return array|null
     */
    protected function getChanges($cursor)
    {
        $url = $this->domain . '/api/v1/changes?limit=' . $this->limit;
        if (!empty($cursor)) {
            $url .= '&cursor=' . urlencode($cursor);
        }
        $curl = $this->curlFactory->create();
        $curl->setHeaders(['Authorization' => $this->authorization]);
        $curl->setTimeout(60);
        $curl->get($url);

        $status = (int)$curl->getStatus();
        $body = json_decode((string)$curl->getBody(), true);
        if ($status < 200 || $status >= 300 || !is_array($body)) {
            $this->logger->error(
                'Cmcpro webhook changes api failed: ' . $status . ' ' . $this->downloadGuard->redact($curl->getBody())
            );
            return null;
        }
        return $body;
    }

    /**
     * Process Changes
     *
     * @param array $items
     * @return void
     */
    protected function processChanges(array $items)
    {
        $assetIds = [];
        foreach ($items as $item) {
            if (!empty($item['assetId'])) {
                $assetIds[] = trim((string)$item['assetId']);
            }
        }
        $skusByMedia = [];
        if (!empty($assetIds)) {
            $mediaCollection = $this->cantoMediaTableCollectionFactory->create();
            $mediaCollection->addFieldToFilter('media_id', ['in' => $assetIds]);
            foreach ($mediaCollection as $media) {
                $skusByMedia[strtolower(trim((string)$media['media_id']))][] = $media['sku'];
            }
        }

        $logs = [];
        $ackItems = [];
        foreach ($items as $item) {
            $assetId = trim((string)($item['assetId'] ?? ''));
            if ($assetId === '') {
                continue;
            }
            $generation = (int)($item['generation'] ?? 0);

            $skus = array_unique($skusByMedia[strtolower($assetId)] ?? []);
            $skus = array_values(array_filter($skus, function ($sku) {
                return (bool)$this->productResource->getIdBySku($sku);
            }));

            if (empty($skus)) {
                $status = 'not_in_magento';
                $message = 'Asset not found in Magento.';
            } else {
                $failed = [];
                foreach ($skus as $sku) {
                    if (!isset($this->syncedSkus[$sku])) {
                        $this->syncedSkus[$sku] = $this->syncSku($sku);
                    }
                    if (!$this->syncedSkus[$sku]) {
                        $failed[] = $sku;
                    }
                }
                if (empty($failed)) {
                    $status = 'success';
                    $message = 'Sku synced successfully.';
                } else {
                    $status = 'failed';
                    $message = 'Sync failed for sku: ' . implode(', ', $failed);
                }
            }

            if ($status !== 'failed') {
                $ackItems[] = [
                    'assetId' => $assetId,
                    'generation' => $generation,
                    'status' => $status
                ];
            }
            $logs[] = [
                'asset_id' => $assetId,
                'generation' => $generation,
                'action' => isset($item['action']) ? (string)$item['action'] : null,
                'sku' => implode(', ', $skus),
                'status' => $status,
                'ack_result' => null,
                'message' => $message
            ];
        }

        if (!empty($ackItems)) {
            $ackResults = $this->sendAck($ackItems);
            foreach ($logs as $k => $log) {
                if ($log['status'] === 'failed') {
                    continue;
                }
                if ($ackResults === null) {
                    $logs[$k]['ack_result'] = 'failed';
                    $logs[$k]['message'] .= ' Ack api failed.';
                } else {
                    $logs[$k]['ack_result'] = $ackResults[strtolower($log['asset_id'])] ?? 'not_acked';
                    if ($logs[$k]['ack_result'] === 'not_acked') {
                        $logs[$k]['message'] .= ' Ack response: '
                            . substr($this->downloadGuard->redact($this->ackResponse), 0, 1000);
                    }
                }
            }
        }
        if (!empty($logs)) {
            $this->resource->getConnection()->insertMultiple(
                $this->resource->getTableName(self::LOG_TABLE),
                $logs
            );
        }
    }

    /**
     * Sync Sku
     *
     * @param string $sku
     * @return bool
     */
    protected function syncSku($sku)
    {
        try {
            $storeId = $this->storeManager->getStore()->getId();
            $get_data = $this->datahelper->getImageSyncWithProperties(
                trim(preg_replace('/[^A-Za-z0-9-]/', '_', $sku)),
                null,
                $this->metaProperties['collection_data_value']
            );
            if (empty($get_data) || !$this->updateAllSku->getIsJSON($get_data)) {
                return false;
            }
            $respon_array = json_decode($get_data, true);
            if ($respon_array['status'] != 1) {
                return false;
            }
            $convert_array = json_decode($respon_array['data'], true);
            if ($convert_array['status'] == 1) {
                $this->updateAllSku->getDataItem(
                    $storeId,
                    'all_attribute',
                    $convert_array,
                    $this->metaProperties['collection_data_slug_val'],
                    $sku
                );
            } else {
                $this->productAction->updateAttributes(
                    [$this->productResource->getIdBySku($sku)],
                    [
                        'canto_multi_img' => null,
                        'canto_isMain' => null,
                        'canto_auto_replace' => null
                    ],
                    $storeId
                );
                $this->updateAllSku->getInsertDataTable([
                    "sku" => $sku,
                    "message" => $convert_array['data'],
                    "data_type" => "",
                    "lable" => "0"
                ]);
            }
        } catch (\Exception $e) {
            $this->logger->error('Cmcpro webhook sku sync failed: ' . $sku . ' ' . $e->getMessage());
            return false;
        }
        return true;
    }

    /**
     * Send Ack
     *
     * @param array $items
     * @return array|null
     */
    protected function sendAck(array $items)
    {
        $curl = $this->curlFactory->create();
        $curl->setHeaders([
            'Content-Type' => 'application/json',
            'Authorization' => $this->authorization
        ]);
        $curl->setTimeout(60);
        $curl->post($this->domain . '/api/v1/changes/ack', json_encode(['items' => $items]));

        $status = (int)$curl->getStatus();
        $this->ackResponse = (string)$curl->getBody();
        $body = json_decode($this->ackResponse, true);
        if ($status < 200 || $status >= 300 || !is_array($body)) {
            $this->logger->error(
                'Cmcpro webhook ack api failed: ' . $status . ' ' . $this->downloadGuard->redact($this->ackResponse)
            );
            return null;
        }

        $rows = $body['results'] ?? ($body['data']['results'] ?? []);
        if (empty($rows) || !is_array($rows)) {
            $this->logger->error(
                'Cmcpro webhook ack api results not found: ' . $this->downloadGuard->redact($this->ackResponse)
            );
            return [];
        }

        $results = [];
        foreach ($rows as $row) {
            if (!empty($row['assetId'])) {
                $results[strtolower(trim((string)$row['assetId']))] = (string)($row['result'] ?? '');
            }
        }
        return $results;
    }
}
