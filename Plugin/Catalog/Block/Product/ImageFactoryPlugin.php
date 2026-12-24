<?php

namespace DamConsultants\Cmcpro\Plugin\Catalog\Block\Product;

use Magento\Catalog\Block\Product\ImageFactory;
use Magento\Catalog\Model\Product;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use DamConsultants\Cmcpro\Model\AssetCache;

class ImageFactoryPlugin
{
    /**
     * @var \Magento\Catalog\Api\ProductRepositoryInterface
     */
    private $productRepository;

    /**
     * @var AssetRepository
     */
    private $assetRepository;

    /**
     * @var AssetCache
     */
    private $assetCache;

    /**
     * In-request cache of loaded products keyed by product id
     *
     * @var \Magento\Catalog\Api\Data\ProductInterface[]
     */
    private $productCache = [];

    /**
     * Constructor
     *
     * $assetCache is optional so the plugin keeps working on installs whose
     * compiled DI (generated/) predates this argument; it is resolved from the
     * ObjectManager as a fallback. A normal setup:di:compile injects it directly.
     *
     * @param \Magento\Catalog\Api\ProductRepositoryInterface $productRepository
     * @param AssetRepository $assetRepository
     * @param AssetCache|null $assetCache
     */
    public function __construct(
        \Magento\Catalog\Api\ProductRepositoryInterface $productRepository,
        AssetRepository $assetRepository,
        AssetCache $assetCache
    ) {
        $this->productRepository = $productRepository;
        $this->assetRepository = $assetRepository;
        $this->assetCache = $assetCache;
    }

    /**
     * Plugin for ImageFactory::create()
     *
     * @param ImageFactory $subject
     * @param \Closure $proceed
     * @param Product $product
     * @param string $imageId
     * @param array|null $attributes
     * @return \Magento\Catalog\Block\Product\Image
     * @throws NoSuchEntityException
     */
    public function aroundCreate(
        ImageFactory $subject,
        \Closure $proceed,
        Product $product,
        string $imageId,
        ?array $attributes = null
    ) {
        $attributes = $attributes ?? [];
        $productId = $product->getId();
        if (!isset($this->productCache[$productId])) {
            $this->productCache[$productId] = $this->productRepository->getById($productId);
        }
        $productDetails = $this->productCache[$productId];
        $useCantoCdn = $productDetails->getData('use_canto_cdn');
        $cantoImages = $productDetails->getData('canto_multi_img');

        if ($useCantoCdn && !empty($cantoImages)) {
            $jsonValue = json_decode($cantoImages, true);
            $imageUrl = null;
            if (is_array($jsonValue)) {
                foreach ($jsonValue as $values) {
                    if (isset($values['image_role'])
                        && is_array($values['image_role'])
                        && in_array('Small', $values['image_role'])
                        && isset($values['thum_url'])
                    ) {
                        $imageUrl = trim($values['thum_url']);
                        break;
                    }
                }
            }

            if ($imageUrl) {
                // Canto /direct/ URLs are hot-link protected and won't load in the
                // storefront browser; serve a locally cached copy instead.
                $attributes['src'] = $this->assetCache->getLocalUrl($imageUrl);
            }
        }

        return $proceed($product, $imageId, $attributes);
    }
}
