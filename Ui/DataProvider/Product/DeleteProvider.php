<?php

namespace DamConsultants\Cmcpro\Ui\DataProvider\Product;

use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoDeleteDataCollectionFactory;

class DeleteProvider extends \Magento\Ui\DataProvider\AbstractDataProvider
{
    /**
     * @var $collection
     */
    protected $collection;
    /**
     * @param CantoDeleteDataCollectionFactory $CantoDeleteDataCollectionFactory
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        CantoDeleteDataCollectionFactory $CantoDeleteDataCollectionFactory,
        $name,
        $primaryFieldName,
        $requestFieldName,
        array $meta = [],
        array $data = []
    ) {
        $collection = $CantoDeleteDataCollectionFactory;
        parent::__construct(
            $name,
            $primaryFieldName,
            $requestFieldName,
            $meta,
            $data
        );
        return $this->collection = $CantoDeleteDataCollectionFactory->create();
    }
}
