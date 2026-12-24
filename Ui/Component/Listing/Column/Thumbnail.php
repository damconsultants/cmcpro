<?php
/**
 * Copyright © Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 */
namespace DamConsultants\Cmcpro\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponent\ContextInterface;

class Thumbnail extends \Magento\Ui\Component\Listing\Columns\Column
{
    /**
     * @var $name
     */
    public const NAME = 'thumbnail';
    /**
     * @var $alt
     */
    public const ALT_FIELD = 'name';

    /**
     * @var \Magento\Catalog\Helper\Image
     */
    private $imageHelper;

    /**
     * @var \Magento\Framework\UrlInterface
     */
    private $urlBuilder;

    /**
     * @var \Magento\Catalog\Model\ProductRepository
     */
    private $_productRepository;

    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param \Magento\Catalog\Helper\Image $imageHelper
     * @param \Magento\Framework\UrlInterface $urlBuilder
     * @param \Magento\Catalog\Model\ProductRepository $ProductRepository
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        \Magento\Catalog\Helper\Image $imageHelper,
        \Magento\Framework\UrlInterface $urlBuilder,
        \Magento\Catalog\Model\ProductRepository $ProductRepository,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
        $this->imageHelper = $imageHelper;
        $this->urlBuilder = $urlBuilder;
        $this->_productRepository = $ProductRepository;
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
            foreach ($dataSource['data']['items'] as & $item) {
                $image_value = null;
                try {
                    $_product = $this->_productRepository->getById($item['entity_id']);
                    $image_value = $_product->getCantoMultiImg();
                } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
                    $image_value = null;
                }
                if (!empty($image_value)) {
                    $item = $this->applyCantoThumbnail($item, $image_value, $fieldName);
                } else {
                    $item = $this->applyDefaultThumbnail($item, $fieldName);
                }
            }
        }
        return $dataSource;
    }

    /**
     * Use the Cmcpro image with the Thumbnail role (the last match wins)
     *
     * @param array $item
     * @param string $image_value
     * @param string $fieldName
     * @return array
     */
    private function applyCantoThumbnail(array $item, $image_value, $fieldName)
    {
        $item_old_value = json_decode($image_value, true);
        if (!is_array($item_old_value)) {
            return $this->applyDefaultThumbnail($item, $fieldName);
        }
        foreach ($item_old_value as $img) {
            if (!isset($img['image_role']) || !is_array($img['image_role']) || count($img['image_role']) <= 0) {
                continue;
            }
            foreach ($img['image_role'] as $roll) {
                if ($roll == 'Thumbnail' && isset($img['thum_url'])) {
                    $product = new \Magento\Framework\DataObject($item);
                    // Canto /direct/ preview URLs are hot-link/referrer protected, so they
                    // never load in a bare admin <img>. Route them through the server-side
                    // preview proxy (same pattern used by the asset-picker previews), which
                    // fetches the image server-side and streams it back same-origin.
                    $proxied = $this->toProxyUrl($img['thum_url']);
                    $item[$fieldName . '_src'] = $proxied;
                    $item[$fieldName . '_alt'] = $this->getAlt($item) ?: ($img['alt_text'] ?? '');
                    $item[$fieldName . '_link'] = $this->urlBuilder->getUrl(
                        'catalog/product/edit',
                        [
                            'id' => $product->getEntityId(),
                            'store' => $this->context->getRequestParam('store')
                        ]
                    );
                    $item[$fieldName . '_orig_src'] = $proxied;
                }
            }
        }
        return $item;
    }

    /**
     * Wrap a (hot-link protected) Canto preview URL in the admin preview proxy
     * so it is served same-origin and actually renders in the grid <img>.
     *
     * @param string $cantoUrl
     * @return string
     */
    private function toProxyUrl($cantoUrl)
    {
        return $this->urlBuilder->getUrl(
            'canto/index/previewproxy',
            ['_query' => ['url' => $cantoUrl]]
        );
    }

    /**
     * Use the standard Magento product image
     *
     * @param array $item
     * @param string $fieldName
     * @return array
     */
    private function applyDefaultThumbnail(array $item, $fieldName)
    {
        $product = new \Magento\Framework\DataObject($item);
        $imageHelper = $this->imageHelper->init($product, 'product_listing_thumbnail');
        $item[$fieldName . '_src'] = $imageHelper->getUrl();
        $item[$fieldName . '_alt'] = $this->getAlt($item) ?: $imageHelper->getLabel();
        $item[$fieldName . '_link'] = $this->urlBuilder->getUrl(
            'catalog/product/edit',
            ['id' => $product->getEntityId(), 'store' => $this->context->getRequestParam('store')]
        );
        $origImageHelper = $this->imageHelper->init($product, 'product_listing_thumbnail_preview');
        $item[$fieldName . '_orig_src'] = $origImageHelper->getUrl();
        return $item;
    }

    /**
     * Get Alt
     *
     * @param array $row
     *
     * @return null|string
     */
    protected function getAlt($row)
    {
        $altField = $this->getData('config/altField') ?: self::ALT_FIELD;
        return $row[$altField] ?? null;
    }
}
