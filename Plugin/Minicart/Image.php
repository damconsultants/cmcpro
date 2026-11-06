<?php

namespace DamConsultants\Cmcpro\Plugin\Minicart;

class Image
{
    /**
     * @var $_registry
     */
    protected $_registry;
    /**
     * @var $_registry
     */
    protected $product;

    /**
     * Image
     * @param \Magento\Framework\Registry $Registry
     * @param \Magento\Catalog\Model\Product $product
     */
    public function __construct(
        \Magento\Framework\Registry $Registry,
        \Magento\Catalog\Model\Product $product
    ) {
        $this->_registry = $Registry;
        $this->product = $product;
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
        $product = $this->product->load($productId);
        $cantoImage = $product->getData('canto_multi_img');
        if (empty($cantoImage)) {
            $data['product_image']['src'];
            return $data;
        }

        $json_value = json_decode($cantoImage, true);
        if (!is_array($json_value) || empty($json_value)) {
            $data['product_image']['src'];
            return $data;
        }

        $thumbnailUrl = $this->findThumbnailUrl($json_value);
        if ($thumbnailUrl !== null) {
            $data['product_image']['src'] = $thumbnailUrl;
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
            if (!isset($values['image_role'])) {
                continue;
            }
            foreach ($values['image_role'] as $image_role) {
                if ($image_role == $thumbnail) {
                    $image_values = trim($values['thum_url']);
                }
            }
        }
        return $image_values;
    }
}
