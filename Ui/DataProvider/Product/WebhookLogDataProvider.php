<?php

namespace DamConsultants\Cmcpro\Ui\DataProvider\Product;

use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoWebhookLogCollectionFactory;

class WebhookLogDataProvider extends \Magento\Ui\DataProvider\AbstractDataProvider
{
    /**
     * @var $collection
     */
    protected $collection;

    /**
     * @param CantoWebhookLogCollectionFactory $webhookLogCollectionFactory
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        CantoWebhookLogCollectionFactory $webhookLogCollectionFactory,
        $name,
        $primaryFieldName,
        $requestFieldName,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct(
            $name,
            $primaryFieldName,
            $requestFieldName,
            $meta,
            $data
        );
        $this->collection = $webhookLogCollectionFactory->create();
    }
}
