<?php

namespace DamConsultants\Cmcpro\Plugin\Wishlist;

class Image
{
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
     * @param \Magento\Catalog\Api\ProductRepositoryInterface $productRepository
     * @param \DamConsultants\Cmcpro\Model\AssetCache $assetCache
     */
    public function __construct(
        \Magento\Catalog\Api\ProductRepositoryInterface $productRepository,
        \DamConsultants\Cmcpro\Model\AssetCache $assetCache
    ) {
        $this->productRepository = $productRepository;
        $this->assetCache = $assetCache;
    }

    /**
     * After Get Section Data
     *
     * @param \Magento\Wishlist\CustomerData\Wishlist $subject
     * @param array $result
     * @return array
     */
    public function afterGetSectionData(
        \Magento\Wishlist\CustomerData\Wishlist $subject,
        $result
    ) {
        if (empty($result['items'])) {
            return $result;
        }

        foreach ($result['items'] as $key => $item) {
            if (empty($item['product_id'])) {
                continue;
            }
            try {
                $product = $this->productRepository->getById($item['product_id']);
            } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
                continue;
            }
            $cantoImages = $product->getData('canto_multi_img');
            if (!$product->getData('use_canto_cdn') || empty($cantoImages)) {
                continue;
            }

            $jsonValue = json_decode($cantoImages, true);
            if (!is_array($jsonValue)) {
                continue;
            }
            foreach ($jsonValue as $values) {
                if (isset($values['image_role'])
                    && in_array('Small', (array)$values['image_role'])
                    && isset($values['thum_url'])
                ) {
                    // Canto /direct/ URLs are hot-link protected; serve a locally cached
                    // copy so the wishlist thumbnail actually renders.
                    $result['items'][$key]['image']['src'] = $this->assetCache->getLocalUrl(trim($values['thum_url']));
                    break;
                }
            }
        }
        return $result;
    }
}