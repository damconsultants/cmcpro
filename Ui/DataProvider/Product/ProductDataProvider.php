<?php

namespace DamConsultants\Cmcpro\Ui\DataProvider\Product;

use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoSycDataCollectionFactory;

class ProductDataProvider extends \Magento\Ui\DataProvider\AbstractDataProvider
{
    /**
     * @var $collection
     */
    protected $collection;
    /**
     * @param CantoSycDataCollectionFactory $CantoSycDataCollectionFactory
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        CantoSycDataCollectionFactory $CantoSycDataCollectionFactory,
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
