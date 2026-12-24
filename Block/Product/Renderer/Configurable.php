<?php
namespace DamConsultants\Cmcpro\Block\Product\Renderer;

use Magento\Catalog\Model\Product;

class Configurable extends \Magento\Swatches\Block\Product\Renderer\Configurable
{
    /**
     * Get swatch product image
     *
     * @param Product $childProduct
     * @param mixed $imageType
     * @return mixed
     */
    protected function getSwatchProductImage(Product $childProduct, $imageType)
    {
        $cantoImage = $childProduct->getCantoMultiImg();
        $use_canto_both_image = $childProduct->getUseCantoBothImage();
        $use_canto_cdn = $childProduct->getUseCantoCdn();
        if ($this->getRequest()->getFullActionName() != 'catalog_product_view'
            || !($use_canto_cdn == 1 || $use_canto_both_image == 1)
            || !$cantoImage
        ) {
            return parent::getSwatchProductImage($childProduct, $imageType);
        }
        return $this->findCantoSwatchUrl($cantoImage);
    }

    /**
     * Get the thumb URL of the first Cmcpro image with the Swatch role, or null when none
     *
     * @param string $cantoImageJson
     * @return string|null
     */
    private function findCantoSwatchUrl($cantoImageJson)
    {
        $decodedCantoImages = json_decode($cantoImageJson, true);
        if (!is_array($decodedCantoImages)) {
            return null;
        }
        foreach ($decodedCantoImages as $cantoImage) {
            if (!is_array($cantoImage)
                || !isset($cantoImage['item_type'])
                || $cantoImage['item_type'] != 'IMAGE'
                || !isset($cantoImage['image_role'])
                || !is_array($cantoImage['image_role'])
            ) {
                continue;
            }
            foreach ($cantoImage['image_role'] as $image_role) {
                if ($image_role == 'Swatch' && isset($cantoImage['thum_url'])) {
                    return $cantoImage['thum_url'];
                }
            }
        }
        return null;
    }
}
