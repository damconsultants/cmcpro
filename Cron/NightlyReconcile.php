<?php
/**
 * DamConsultants_Cmcpro
 *
 * CMP-769 R3 nightly full reconciliation. Over time the Magento side can drift from
 * Canto (a change that was not synced, an asset removed in Canto, etc.). This cron
 * re-queues every connector-managed product (one that currently holds Canto media) so
 * UpdateAllSku re-checks it against Canto and corrects any drift. It only fills the
 * queue; the existing batch cron drains it with its own throttling, so one nightly run
 * cannot overload a low-RAM host.
 *
 * Disabled by default (admin toggle) because it needs a live Canto account to be
 * useful and should be switched on deliberately.
 */

namespace DamConsultants\Cmcpro\Cron;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Math\Random;
use Psr\Log\LoggerInterface;

class NightlyReconcile
{
    /**
     * Admin toggle for this cron (off by default)
     */
    public const XML_PATH_ENABLE = 'cronimageconfig/nightly_reconcile/reconcile_enable';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var ProductResource
     */
    private $productResource;

    /**
     * @var Random
     */
    private $mathRandom;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param ResourceConnection $resource
     * @param ProductResource $productResource
     * @param Random $mathRandom
     * @param LoggerInterface $logger
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ResourceConnection $resource,
        ProductResource $productResource,
        Random $mathRandom,
        LoggerInterface $logger
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->resource = $resource;
        $this->productResource = $productResource;
        $this->mathRandom = $mathRandom;
        $this->logger = $logger;
    }

    /**
     * Re-queue every product that currently holds Canto media.
     *
     * @return void
     */
    public function execute()
    {
        if (!$this->scopeConfig->isSetFlag(self::XML_PATH_ENABLE)) {
            return;
        }
        $connection = $this->resource->getConnection();
        $attributeId = $this->getAttributeId($connection);
        if (!$attributeId) {
            return;
        }

        $linkField = $this->productResource->getLinkField();
        $skus = $connection->fetchCol(
            $connection->select()
                ->distinct()
                ->from(['e' => $this->resource->getTableName('catalog_product_entity')], ['sku'])
                ->join(
                    ['t' => $this->resource->getTableName('catalog_product_entity_text')],
                    't.' . $linkField . ' = e.' . $linkField,
                    []
                )
                ->where('t.attribute_id = ?', $attributeId)
                ->where('t.value IS NOT NULL')
                ->where('t.value != ?', '')
                ->where('t.value != ?', '[]')
        );

        $queue = $this->resource->getTableName('canto_update_sku');
        $alreadyPending = array_flip($connection->fetchCol(
            $connection->select()->from($queue, ['sku'])->where('status = ?', 'pending')
        ));

        $token = $this->mathRandom->getRandomNumber(10000000, 99999999);
        $added = 0;
        foreach ($skus as $sku) {
            if ($sku === null || $sku === '' || isset($alreadyPending[$sku])) {
                continue;
            }
            $connection->insert($queue, [
                'sku' => $sku,
                'select_attribute' => 'all_attribute',
                'select_store' => 'all_store',
                'status' => 'pending',
                'token' => $token,
            ]);
            $alreadyPending[$sku] = true;
            $added++;
        }

        $this->logger->info(
            'Cmcpro nightly reconcile queued ' . $added . ' SKU(s) of ' . count($skus) . ' with Canto media.'
        );
    }

    /**
     * Resolve the canto_multi_img product attribute id.
     *
     * @param \Magento\Framework\DB\Adapter\AdapterInterface $connection
     * @return int
     */
    private function getAttributeId($connection)
    {
        return (int) $connection->fetchOne(
            $connection->select()
                ->from(['a' => $this->resource->getTableName('eav_attribute')], ['attribute_id'])
                ->join(
                    ['et' => $this->resource->getTableName('eav_entity_type')],
                    'a.entity_type_id = et.entity_type_id',
                    []
                )
                ->where('et.entity_type_code = ?', 'catalog_product')
                ->where('a.attribute_code = ?', 'canto_multi_img')
        );
    }
}
