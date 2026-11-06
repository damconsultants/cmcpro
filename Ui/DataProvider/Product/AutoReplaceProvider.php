<?php

namespace DamConsultants\Cmcpro\Ui\DataProvider\Product;

use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoAutoReplaceDataCollectionFactory;

class AutoReplaceProvider extends \Magento\Ui\DataProvider\AbstractDataProvider
{
    /**
     * @var $collection
     */
    protected $collection;
    /**
     * @param CantoAutoReplaceDataCollectionFactory $CantoAutoReplaceDataCollectionFactory
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        CantoAutoReplaceDataCollectionFactory $CantoAutoReplaceDataCollectionFactory,
        $name,
        $primaryFieldName,
        $requestFieldName,
        array $meta = [],
        array $data = []
    ) {
        $collection = $CantoAutoReplaceDataCollectionFactory;
        parent::__construct(
            $name,
            $primaryFieldName,
            $requestFieldName,
            $meta,
            $data
        );
        return $this->collection = $CantoAutoReplaceDataCollectionFactory->create();
    }
}
