<?php

namespace DamConsultants\Cmcpro\Ui\DataProvider\Product;

use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoConfigSyncDataCollectionFactory;

class SyncDataProvider extends \Magento\Ui\DataProvider\AbstractDataProvider
{
    /**
     * @var $collection
     */
    protected $collection;
    /**
     * @param CantoConfigSyncDataCollectionFactory $CantoSycDataCollectionFactory
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        CantoConfigSyncDataCollectionFactory $CantoSycDataCollectionFactory,
        $name,
        $primaryFieldName,
        $requestFieldName,
        array $meta = [],
        array $data = []
    ) {
        $collection = $CantoSycDataCollectionFactory;
        parent::__construct(
            $name,
            $primaryFieldName,
            $requestFieldName,
            $meta,
            $data
        );
        return $this->collection = $CantoSycDataCollectionFactory->create();
    }
}
