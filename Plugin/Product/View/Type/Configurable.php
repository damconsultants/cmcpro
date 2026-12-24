<?php

namespace DamConsultants\Cmcpro\Plugin\Product\View\Type;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Catalog\Helper\Product as ProductHelper;
use Magento\ConfigurableProduct\Block\Product\View\Type\Configurable as ConfigurableBlock;

class Configurable
{
    /**
     * @var Json
     */
    protected $serializer;
    /**
     * @var ProductHelper
     */
    protected $productHelper;
    /**
     * @var \Magento\ConfigurableProduct\Helper\Data
     */
    protected $helper;
    /**
     * @var \DamConsultants\Cmcpro\Helper\Data
     */
    protected $cantohelper;

    /**
     * Constructor
     *
     * @param Json $serializer
     * @param ProductHelper $productHelper
     * @param \Magento\ConfigurableProduct\Helper\Data $helper
     * @param \DamConsultants\Cmcpro\Helper\Data $cantohelper
     */
    public function __construct(
        Json $serializer,
        ProductHelper $productHelper,
        \Magento\ConfigurableProduct\Helper\Data $helper,
        \DamConsultants\Cmcpro\Helper\Data $cantohelper
    ) {
        $this->serializer = $serializer;
        $this->helper = $helper;
        $this->productHelper = $productHelper;
        $this->cantohelper = $cantohelper;
    }

    /**
     * After get json config
     *
     * @param ConfigurableBlock $subject
     * @param mixed $result
     * @return mixed
     */
    public function afterGetJsonConfig(ConfigurableBlock $subject, $result)
    {
        if (!$this->hasCantoData($subject)) {
            return $result;
        }

        $config = $this->serializer->unserialize($result);
        if (!is_array($config)) {
            return $result;
        }
        $config['images'] = $this->getOptionImages($subject);
        $config['enable'] = $this->cantohelper->cantoimageconfig();
        return $this->serializer->serialize($config);
    }

    /**
     * Check whether any allowed product actually carries Cmcpro data
     *
     * @param ConfigurableBlock $subject
     * @return bool
     */
    private function hasCantoData(ConfigurableBlock $subject)
    {
        foreach ($subject->getAllowProducts() as $product) {
            if (($product->getUseCantoBothImage() == 1 || $product->getUseCantoCdn() == 1)
                && !empty($product->getData('canto_multi_img'))
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get option images
     *
     * @param ConfigurableBlock $subject
     * @return mixed
     */
    protected function getOptionImages(ConfigurableBlock $subject)
    {
        $images = [];
        foreach ($subject->getAllowProducts() as $product) {
            $use_canto_both_image = $product->getUseCantoBothImage();
            $use_canto_cdn = $product->getUseCantoCdn();

            if ($use_canto_both_image == 1) {
                // Cmcpro images followed after gallery images
                $cantoImageData = $this->getCantoImageData($product);
                $galleryImages = $this->getGalleryImageData($product);
                $images[$product->getId()] = $this->appendImages($galleryImages, $cantoImageData);
            } elseif ($use_canto_cdn == 1) {
                // Cmcpro images only
                $images[$product->getId()] = $this->getCantoImageData($product);
            } else {
                // Gallery images only
                $images[$product->getId()] = $this->getGalleryImageData($product);
            }
        }
        return $images;
    }

    /**
     * Build image data from the product's Cmcpro attribute
     *
     * @param \Magento\Catalog\Model\Product $product
     * @return array
     */
    private function getCantoImageData($product)
    {
        $cantoImageData = [];
        $cantoImages = $product->getData('canto_multi_img');
        if (!$cantoImages) {
            return $cantoImageData;
        }

        $decodedCantoImages = json_decode($cantoImages, true);
        if (!is_array($decodedCantoImages)) {
            return $cantoImageData;
        }

        // Once a Base image is found, isMain stays true for the remaining items (existing behaviour)
        $role_image = false;
        foreach ($decodedCantoImages as $key => $cantoImage) {
            if (!is_array($cantoImage)) {
                continue;
            }
            if ($this->isBaseImage($cantoImage)) {
                $role_image = true;
            }
            $cantoImageData[] = $this->buildCantoImageItem($cantoImage, $key, $role_image);
        }

        return $cantoImageData;
    }

    /**
     * Check whether a Cmcpro item is an image with the Base role
     *
     * @param array $cantoImage
     * @return bool
     */
    private function isBaseImage($cantoImage)
    {
        if (!isset($cantoImage['item_type'])
            || $cantoImage['item_type'] != 'IMAGE'
            || !isset($cantoImage['image_role'])
            || !is_array($cantoImage['image_role'])
        ) {
            return false;
        }

        $isBase = false;
        foreach ($cantoImage['image_role'] as $image_role) {
            if ($image_role == 'Base') {
                $isBase = true;
            }
        }

        return $isBase;
    }

    /**
     * Build a single gallery item from a Cmcpro record
     *
     * @param array $cantoImage
     * @param int|string $key
     * @param bool $role_image
     * @return array
     */
    private function buildCantoImageItem($cantoImage, $key, $role_image)
    {
        $itemType = $cantoImage['item_type'] ?? '';
        return [
            'thumb' => $cantoImage['thum_url'] ?? '',
            'img' => $cantoImage['item_url'] ?? '',
            'full' => $cantoImage['item_url'] ?? '',
            'caption' => $cantoImage['alt_text'] ?? '',
            'position' => $key + 1,
            'isMain' => $role_image,
            'type' => ($itemType == 'IMAGE') ? 'image' : 'video',
            'videoUrl' => ($itemType == 'VIDEO') ? ($cantoImage['item_url'] ?? null) : null,
            'src' => ($itemType == 'VIDEO') ? ($cantoImage['item_url'] ?? null) : null,
        ];
    }

    /**
     * Build image data from the product's Magento media gallery
     *
     * @param \Magento\Catalog\Model\Product $product
     * @return array
     */
    private function getGalleryImageData($product)
    {
        $productImages = $this->helper->getGalleryImages($product) ?: [];
        $galleryImages = [];
        foreach ($productImages as $image) {
            $galleryImages[] = [
                'thumb' => $image->getData('small_image_url'),
                'img' => $image->getData('medium_image_url'),
                'full' => $image->getData('large_image_url'),
                'caption' => $image->getLabel(),
                'position' => $image->getPosition(),
                'isMain' => $image->getFile() == $product->getImage(),
                'type' => $image->getMediaType() ? str_replace('external-', '', $image->getMediaType()) : '',
                'videoUrl' => $image->getVideoUrl(),
            ];
        }

        return $galleryImages;
    }

    /**
     * Append items of the second list to the first (same result as array_merge for list arrays)
     *
     * @param array $first
     * @param array $second
     * @return array
     */
    private function appendImages(array $first, array $second)
    {
        foreach ($second as $item) {
            $first[] = $item;
        }

        return $first;
    }
}
