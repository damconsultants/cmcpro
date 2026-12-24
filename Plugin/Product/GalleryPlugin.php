<?php

namespace DamConsultants\Cmcpro\Plugin\Product;

use Magento\Catalog\Block\Product\View\Gallery;
use Magento\Framework\DataObject;
use DamConsultants\Cmcpro\Model\AssetCache;

class GalleryPlugin
{
    /**
     * @var AssetCache
     */
    private $assetCache;

    /**
     * $assetCache is optional so the plugin keeps working on installs whose
     * compiled DI (generated/) predates this argument; it is resolved from the
     * ObjectManager as a fallback. A normal setup:di:compile injects it directly.
     *
     * @param AssetCache $assetCache
     */
    public function __construct(AssetCache $assetCache)
    {
        $this->assetCache = $assetCache;
    }

    /**
     * Modify the gallery JSON data
     *
     * @param Gallery $subject
     * @param callable $proceed
     * @return string
     */
    public function aroundGetGalleryImagesJson(Gallery $subject, callable $proceed)
    {
        $product = $subject->getProduct();

        $useCantoCdn = $product->getData('use_canto_cdn');
        $useCantoBothImage = $product->getData('use_canto_both_image');
        $imagesItems = [];
        if ($useCantoBothImage == 1) {
            $imagesItems = $this->getCantoGalleryItems($product, 'image');
        } elseif ($useCantoCdn == 1) {
            $imagesItems = $this->getCantoGalleryItems($product, 'Base');
        }
        // Fallback to default gallery images if not using Cmcpro
        if (empty($imagesItems)) {
            return $proceed();
        }

        return json_encode($imagesItems);
    }

    /**
     * Build gallery items from the product's Cmcpro media
     *
     * Once an image with $mainRoleName is found, isMain stays 1 for the remaining items (existing behaviour).
     *
     * @param \Magento\Catalog\Model\Product $product
     * @param string $mainRoleName role that marks an image as main ('image' or 'Base')
     * @return array
     */
    private function getCantoGalleryItems($product, $mainRoleName)
    {
        $imagesItems = [];
        if (empty($product->getData('canto_multi_img'))) {
            return $imagesItems;
        }

        $cantoImage = $product->getData('canto_multi_img');
        $jsonValue = json_decode($cantoImage, true);
        if (!is_array($jsonValue)) {
            return $imagesItems;
        }
        $roleImage = 0;
        foreach ($jsonValue as $key => $values) {
            if (!is_array($values)) {
                continue;
            }
            $itemType = $values['item_type'] ?? '';
            // Canto /direct/ URLs are hot-link protected; serve a locally cached copy.
            $imageValues = isset($values['thum_url']) ? $this->assetCache->getLocalUrl(trim($values['thum_url'])) : '';
            // Synced videos use Canto's public /play derivative; cache it locally so
            // the storefront plays a same-origin <video> instead of a dead Canto URL.
            $videoUrl = null;
            if ($itemType == 'VIDEO' && !empty($values['item_url'])) {
                $videoUrl = $this->assetCache->getLocalVideoUrl(trim($values['item_url']));
            }

            if ($itemType == 'IMAGE' && isset($values['image_role']) && is_array($values['image_role'])) {
                foreach ($values['image_role'] as $imageRole) {
                    if ($imageRole == $mainRoleName) {
                        $roleImage = 1;
                    }
                }
            }

            $imageItem = new DataObject([
                'thumb' => $imageValues,
                'img' => $imageValues,
                'full' => $imageValues,
                'caption' => $product->getName(),
                'position' => $key + 1,
                'isMain' => $roleImage,
                'videoUrl' => $videoUrl,
                "src" => $videoUrl,
                "type" => ($itemType == 'VIDEO') ? 'iframe' : 'image'
            ]);

            $imagesItems[] = $imageItem->toArray();
        }

        return $imagesItems;
    }
}
