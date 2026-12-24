<?php

namespace DamConsultants\Cmcpro\Plugin\CatalogGraphQl;

use DamConsultants\Cmcpro\Model\AssetCache;
use Magento\CatalogGraphQl\Model\Resolver\Product\ProductImage\Url;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;

class ProductImageUrl
{
    /**
     * @var ProductResource
     */
    protected $productResource;

    /**
     * @var AssetCache
     */
    private $assetCache;

    /**
     * @var array
     */
    protected $roleMap = [
        'image' => 'Base',
        'small_image' => 'Small',
        'thumbnail' => 'Thumbnail',
        'swatch_image' => 'Swatch'
    ];

    /**
     * ProductImageUrl
     *
     * @param ProductResource $productResource
     * @param AssetCache|null $assetCache
     */
    public function __construct(
        ProductResource $productResource,
        AssetCache $assetCache
    ) {
        $this->productResource = $productResource;
        $this->assetCache = $assetCache;
    }

    /**
     * Return Cmcpro URL for image, small_image, thumbnail
     *
     * @param Url $subject
     * @param mixed $result
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @param array|null $value
     * @param array|null $args
     * @return mixed
     */
    public function afterResolve(
        Url $subject,
        $result,
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ) {
        if (!isset($value['model']) || !isset($value['image_type']) || !isset($this->roleMap[$value['image_type']])) {
            return $result;
        }
        $product = $value['model'];
        $storeId = (int)$context->getExtensionAttributes()->getStore()->getId();
        $useCantoCdn = $product->getData('use_canto_cdn');
        if ($useCantoCdn === null) {
            $useCantoCdn = $this->productResource->getAttributeRawValue($product->getId(), 'use_canto_cdn', $storeId);
        }
        if ($useCantoCdn != 1) {
            return $result;
        }
        $cantoImage = $product->getData('canto_multi_img');
        if ($cantoImage === null) {
            $cantoImage = $this->productResource->getAttributeRawValue($product->getId(), 'canto_multi_img', $storeId);
        }
        $json_value = !empty($cantoImage) ? json_decode($cantoImage, true) : [];
        if (!is_array($json_value)) {
            return $result;
        }
        $role = $this->roleMap[$value['image_type']];
        foreach ($json_value as $values) {
            if (isset($values['image_role']) && is_array($values['image_role']) && in_array($role, $values['image_role'])) {
                // Canto /direct/ URLs are hot-link protected and fail in a PWA browser,
                // so return the locally cached copy (same as the storefront).
                if ($role === 'Base' && !empty($values['item_url'])) {
                    // Base image role should expose the full-size asset, not the thumbnail
                    return $this->assetCache->getLocalUrl(trim($values['item_url']));
                }
                if (isset($values['thum_url'])) {
                    return $this->assetCache->getLocalUrl(trim($values['thum_url']));
                }
            }
        }
        return $result;
    }
}
