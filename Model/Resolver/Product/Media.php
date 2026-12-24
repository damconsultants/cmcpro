<?php

namespace DamConsultants\Cmcpro\Model\Resolver\Product;

use DamConsultants\Cmcpro\Model\AssetCache;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;

class Media implements ResolverInterface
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
     * Media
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
     * Resolve Cmcpro media
     *
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @param array|null $value
     * @param array|null $args
     * @return array
     * @throws LocalizedException
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        if (!isset($value['model'])) {
            throw new LocalizedException(__('"model" value should be specified'));
        }
        $product = $value['model'];
        $cantoImage = $product->getData('canto_multi_img');
        if ($cantoImage === null) {
            $storeId = (int)$context->getExtensionAttributes()->getStore()->getId();
            $cantoImage = $this->productResource->getAttributeRawValue($product->getId(), 'canto_multi_img', $storeId);
        }
        if (empty($cantoImage)) {
            return [];
        }
        $json_value = json_decode($cantoImage, true);
        if (!is_array($json_value)) {
            return [];
        }

        $items = [];
        foreach ($json_value as $key => $values) {
            $roles = isset($values['image_role']) && is_array($values['image_role']) ? $values['image_role'] : [];
            $type = $values['item_type'] ?? 'IMAGE';
            $alt_text = $values['alt_text'] ?? '';
            // Canto /direct/ URLs are hot-link protected and fail in a PWA browser, so
            // serve the locally cached copy (same as the storefront) for GraphQL/PWA.
            $thumb = $this->assetCache->getLocalUrl(trim($values['thum_url'] ?? ''));
            $main = $type == 'VIDEO'
                ? $this->assetCache->getLocalVideoUrl(trim($values['item_url'] ?? ''))
                : $thumb;
            $items[] = [
                'url' => $main,
                'thumbnail_url' => $thumb,
                'type' => $type,
                'alt_text' => ($alt_text == '###') ? '' : $alt_text,
                'roles' => $roles,
                'position' => $key + 1,
                'is_main' => in_array('Base', $roles),
                'media_id' => $values['canto_md_id'] ?? null
            ];
        }
        return $items;
    }
}
