<?php

namespace DamConsultants\Cmcpro\Block\Product\Renderer\Listing;

use Magento\Catalog\Model\Product;
use Magento\Swatches\Model\Swatch;

class Configurable extends \Magento\Swatches\Block\Product\Renderer\Listing\Configurable
{
    /**
     * Override the `getVariationMedia` method.
     *
     * @param string $attributeCode
     * @param string $optionId
     * @return array
     */
    protected function getVariationMedia($attributeCode, $optionId)
    {
        $variationProduct = $this->swatchHelper->loadFirstVariationWithSwatchImage(
            $this->getProduct(),
            [$attributeCode => $optionId]
        );

        if (!$variationProduct) {
            $variationProduct = $this->swatchHelper->loadFirstVariationWithImage(
                $this->getProduct(),
                [$attributeCode => $optionId]
            );
        }

        $variationMediaArray = [];
        if (!$variationProduct) {
            return $variationMediaArray;
        }

        if ($this->getRequest()->getFullActionName() == 'catalog_category_view') {
            $cantoImage = $variationProduct->getCantoMultiImg();
            $use_canto_both_image = $variationProduct->getUseCantoBothImage();
            $use_canto_cdn = $variationProduct->getUseCantoCdn();
            if (($use_canto_cdn == 1 || $use_canto_both_image == 1) && $cantoImage) {
                return $this->getCantoSwatchMedia($cantoImage);
            }
        }

        return $this->getDefaultVariationMedia($variationProduct);
    }

    /**
     * Swatch media from the last Cmcpro image with the Swatch role, or [] when none
     *
     * @param string $cantoImageJson
     * @return array
     */
    private function getCantoSwatchMedia($cantoImageJson)
    {
        $variationMediaArray = [];
        $decodedCantoImages = json_decode($cantoImageJson, true);
        if (!is_array($decodedCantoImages)) {
            return $variationMediaArray;
        }
        foreach ($decodedCantoImages as $cantoImage) {
            if ($cantoImage['item_type'] != 'IMAGE' || !isset($cantoImage['image_role'])) {
                continue;
            }
            foreach ($cantoImage['image_role'] as $image_role) {
                if ($image_role == 'Swatch') {
                    $variationMediaArray = [
                        'value' => $cantoImage['thum_url'],
                        'thumb' => $cantoImage['thum_url']
                    ];
                }
            }
        }
        return $variationMediaArray;
    }

    /**
     * Standard Magento swatch media for the variation
     *
     * @param Product $variationProduct
     * @return array
     */
    private function getDefaultVariationMedia($variationProduct)
    {
        return [
            'value' => $this->getSwatchProductImage($variationProduct, Swatch::SWATCH_IMAGE_NAME),
            'thumb' => $this->getSwatchProductImage($variationProduct, Swatch::SWATCH_THUMBNAIL_NAME),
        ];
    }
}
