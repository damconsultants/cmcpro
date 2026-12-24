<?php

namespace DamConsultants\Cmcpro\Model\Resolver\Product;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;

class Documents implements ResolverInterface
{
    /**
     * @var ProductResource
     */
    protected $productResource;

    /**
     * Documents
     *
     * @param ProductResource $productResource
     */
    public function __construct(
        ProductResource $productResource
    ) {
        $this->productResource = $productResource;
    }

    /**
     * Resolve Cmcpro documents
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
        $cantoDoc = $product->getData('canto_document');
        if ($cantoDoc === null) {
            $storeId = (int)$context->getExtensionAttributes()->getStore()->getId();
            $cantoDoc = $this->productResource->getAttributeRawValue($product->getId(), 'canto_document', $storeId);
        }
        if (empty($cantoDoc)) {
            return [];
        }
        $json_value = json_decode($cantoDoc, true);
        if (!is_array($json_value)) {
            return [];
        }

        $docs = [];
        foreach ($json_value as $values) {
            $docs[] = [
                'url' => trim($values['item_url'] ?? ''),
                'name' => trim($values['doc_name'] ?? ''),
                'media_id' => $values['canto_md_id'] ?? null
            ];
        }
        return $docs;
    }
}
