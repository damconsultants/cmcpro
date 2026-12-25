<?php

namespace DamConsultants\Cmcpro\Plugin\Minicart;

class Image
{
    /**
     * @var \Magento\Framework\Registry
     */
    protected $_registry;
    /**
     * @var \Magento\Catalog\Api\ProductRepositoryInterface
     */
    protected $productRepository;
    /**
     * @var \DamConsultants\Cmcpro\Model\AssetCache
     */
    protected $assetCache;

    /**
     * Image
     * @param \Magento\Framework\Registry $Registry
     * @param \Magento\Catalog\Api\ProductRepositoryInterface $productRepository
     * @param \DamConsultants\Cmcpro\Model\AssetCache $assetCache
     */
    public function __construct(
        \Magento\Framework\Registry $Registry,
        \Magento\Catalog\Api\ProductRepositoryInterface $productRepository,
        \DamConsultants\Cmcpro\Model\AssetCache $assetCache
    ) {
        $this->_registry = $Registry;
        $this->productRepository = $productRepository;
        $this->assetCache = $assetCache;
    }

    /**
     * Around Get Item Data
     *
     * @param \Magento\Checkout\CustomerData\AbstractItem $subject
     * @param \Closure $proceed
     * @param \Magento\Quote\Model\Quote\Item $item
     */
    public function aroundGetItemData(
        \Magento\Checkout\CustomerData\AbstractItem $subject,
        \Closure $proceed,
        \Magento\Quote\Model\Quote\Item $item
    ) {
        $data = $proceed($item);
        $productId = $item->getProduct()->getId();
        try {
            $product = $this->productRepository->getById($productId);
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            return $data;
        }
        $cantoImage = $product->getData('canto_multi_img');
        if (empty($cantoImage)) {
            return $data;
        }

        $json_value = json_decode($cantoImage, true);
        if (!is_array($json_value) || empty($json_value)) {
            return $data;
        }

        $thumbnailUrl = $this->findThumbnailUrl($json_value);
        if ($thumbnailUrl !== null) {
            // Canto /direct/ URLs are hot-link protected; serve a locally cached copy
            // so the mini-cart thumbnail actually renders.
            $data['product_image']['src'] = $this->assetCache->getLocalUrl($thumbnailUrl);
        }
        return $data;
    }

    /**
     * Get the thumb URL of the last Cmcpro item with the Thumbnail role
     *
     * @param array $json_value
     * @return string|null
     */
    private function findThumbnailUrl($json_value)
    {
        $thumbnail = 'Thumbnail';
        $image_values = null;
        foreach ($json_value as $values) {
            if (!isset($values['image_role']) || !is_array($values['image_role'])) {
                continue;
            }
            foreach ($values['image_role'] as $image_role) {
                if ($image_role == $thumbnail && isset($values['thum_url'])) {
                    $image_values = trim($values['thum_url']);
                }
            }
        }
        return $image_values;
    }
}
