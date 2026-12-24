<?php

namespace DamConsultants\Cmcpro\Model\Resolver\Product;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;

class Flag implements ResolverInterface
{
    /**
     * @var ProductResource
     */
    protected $productResource;

    /**
     * @var array
     */
    protected $attributeMap = [
        'cmcpro_use_cdn' => 'use_canto_cdn',
        'cmcpro_use_both_image' => 'use_canto_both_image'
    ];

    /**
     * Flag
     *
     * @param ProductResource $productResource
     */
    public function __construct(
        ProductResource $productResource
    ) {
        $this->productResource = $productResource;
    }

    /**
     * Resolve Cmcpro yes/no attribute
     *
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @param array|null $value
     * @param array|null $args
     * @return bool
     * @throws LocalizedException
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        if (!isset($value['model'])) {
            throw new LocalizedException(__('"model" value should be specified'));
        }
        $attributeCode = $this->attributeMap[$field->getName()];
        $product = $value['model'];
        $flag = $product->getData($attributeCode);
        if ($flag === null) {
            $storeId = (int)$context->getExtensionAttributes()->getStore()->getId();
            $flag = $this->productResource->getAttributeRawValue($product->getId(), $attributeCode, $storeId);
        }
        return $flag == 1;
    }
}
