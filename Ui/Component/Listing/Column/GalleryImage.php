<?php

namespace DamConsultants\Cmcpro\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponent\ContextInterface;

class GalleryImage extends \Magento\Ui\Component\Listing\Columns\Column
{
    /**
     * @var $storeManager
     */
    protected $storeManager;

    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        \Magento\Store\Model\StoreManagerInterface $storeManager,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
        $this->storeManager = $storeManager;
    }

    /**
     * Prepare Data Source
     *
     * @param array $dataSource
     * @return array
     */
    public function prepareDataSource(array $dataSource)
    {
        if (isset($dataSource['data']['items'])) {
            $fieldName = $this->getData('name');
            $media_url = $this->storeManager->getStore()
                ->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_MEDIA) . 'catalog/product';
            foreach ($dataSource['data']['items'] as &$item) {
                $src = !empty($item['gallery_file'])
                    ? $media_url . $item['gallery_file']
                    : ($item['item_url'] ?? '');
                $item[$fieldName . '_src'] = $src;
                $item[$fieldName . '_orig_src'] = $src;
                $item[$fieldName . '_alt'] = $item['sku'] ?? '';
            }
        }
        return $dataSource;
    }
}
