<?php

namespace DamConsultants\Cmcpro\Plugin\Product;

class ImportToGalleryPlugin
{
    public const STATUS_FAILED = 0;
    public const STATUS_ADDED = 1;
    public const STATUS_REPLACED = 2;
    public const STATUS_REMOVED = 3;

    /**
     * @var $scopeConfig
     */
    protected $scopeConfig;
    /**
     * @var $productRepository
     */
    protected $productRepository;
    /**
     * @var $file
     */
    protected $file;
    /**
     * @var $driverFile
     */
    protected $driverFile;
    /**
     * @var $resourceConnection
     */
    protected $resourceConnection;
    /**
     * @var $logger
     */
    protected $logger;
    /**
     * @var $isRunning
     */
    protected $isRunning = false;

    /**
     * Import To Gallery Plugin
     *
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     * @param \Magento\Catalog\Api\ProductRepositoryInterface $productRepository
     * @param \Magento\Framework\Filesystem\Io\File $file
     * @param \Magento\Framework\Filesystem\Driver\File $driverFile
     * @param \Magento\Framework\App\ResourceConnection $resourceConnection
     * @param \Psr\Log\LoggerInterface $logger
     */
    public function __construct(
        \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig,
        \Magento\Catalog\Api\ProductRepositoryInterface $productRepository,
        \Magento\Framework\Filesystem\Io\File $file,
        \Magento\Framework\Filesystem\Driver\File $driverFile,
        \Magento\Framework\App\ResourceConnection $resourceConnection,
        \Psr\Log\LoggerInterface $logger
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->productRepository = $productRepository;
        $this->file = $file;
        $this->driverFile = $driverFile;
        $this->resourceConnection = $resourceConnection;
        $this->logger = $logger;
    }

    /**
     * Keep only filename-safe characters (letters, digits, hyphen) so the
     * canto_{SKU}_{assetId} basename stays parseable.
     *
     * @param string $value
     * @return string
     */
    private function safePart($value)
    {
        return preg_replace('/[^A-Za-z0-9-]/', '', (string) $value);
    }

    /**
     * After Update Attributes
     *
     * @param \Magento\Catalog\Model\Product\Action $subject
     * @param \Magento\Catalog\Model\Product\Action $result
     * @param array $productIds
     * @param array $attrData
     * @param int $storeId
     * @return \Magento\Catalog\Model\Product\Action
     */
    public function afterUpdateAttributes($subject, $result, $productIds, $attrData, $storeId)
    {
        if ($this->isRunning || empty($attrData['canto_multi_img'])) {
            return $result;
        }
        $img_array = json_decode($attrData['canto_multi_img'], true);
        if (!is_array($img_array)) {
            return $result;
        }

        $desired = [];
        $desired_md_ids = [];
        foreach ($img_array as $item) {
            $item_url = isset($item['item_url']) ? trim($item['item_url']) : '';
            if (!isset($item['item_type']) || $item['item_type'] != 'IMAGE' || $item_url == '') {
                continue;
            }
            $scheme = strtolower((string) parse_url($item_url, PHP_URL_SCHEME));
            if (!in_array($scheme, ['http', 'https'])) {
                continue;
            }
            // Restrict the server-side fetch below to Canto hosts (SSRF guard): this is
            // the real download path, so without it a backend user could point item_url
            // at an internal/arbitrary host.
            if (!$this->isCantoHost($item_url)) {
                continue;
            }
            $md_id = isset($item['canto_md_id']) ? $item['canto_md_id'] : '';
            // CMP-769 R1: files are named canto_{SKU}_{assetId}. We key everything by
            // the sanitized Canto asset id so one asset maps to one gallery entry.
            $asset_key = $this->safePart($md_id);
            if ($asset_key === '') {
                continue;
            }
            $desired[$asset_key] = $item;
            $desired_md_ids[] = $md_id;
        }

        $img_dir = BP . '/pub/media/wysiwyg/canto_temp/';
        if (!$this->file->fileExists($img_dir)) {
            $this->file->mkdir($img_dir, 0755, true);
        }
        $roles = ['Base' => 'image', 'Small' => 'small_image', 'Thumbnail' => 'thumbnail', 'Swatch' => 'swatch_image'];
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('canto_gallery_data');

        $this->isRunning = true;
        foreach ($productIds as $id) {
            $product = null;
            try {
                $product = $this->productRepository->getById($id, true, 0, true);
                $tracked = $connection->fetchAssoc(
                    $connection->select()
                        ->from($table, ['gallery_file', 'id', 'canto_md_id', 'image_role'])
                        ->where('product_id = ?', $id)
                        ->where('status = ?', self::STATUS_ADDED)
                );
                // Map each tracked (previously ADDED) row to its Canto asset id so the add
                // loop can tell a brand-new image apart from one the admin just deleted
                // from the product gallery. Only new-convention canto_ files take part;
                // legacy cmcpro_ files are migrated (re-added), not treated as deleted.
                $tracked_by_asset = [];
                foreach ($tracked as $tracked_file => $tracked_row) {
                    if (strpos(basename($tracked_file), 'canto_') !== 0) {
                        continue;
                    }
                    $tracked_key = $this->safePart($tracked_row['canto_md_id']);
                    if ($tracked_key !== '') {
                        $tracked_by_asset[$tracked_key] = $tracked_row;
                    }
                }
                $gallery = $product->getData('media_gallery');
                $images = isset($gallery['images']) ? $gallery['images'] : [];
                $existing = [];
                $removed_files = [];
                $gallery_removed_hashes = [];
                $is_changed = false;
                $has_own_image = false;

                foreach ($images as $k => $image) {
                    if (!empty($image['removed'])) {
                        continue;
                    }
                    $base = basename($image['file']);
                    $image_key = null;
                    if (preg_match('/^canto_.+_([A-Za-z0-9-]+)\.[^.]+$/', $base, $match)) {
                        $image_key = $match[1];
                    } elseif (strpos($base, 'cmcpro_') !== 0) {
                        // A manual/admin image – not connector-owned. Leave it alone.
                        $has_own_image = true;
                        continue;
                    }
                    // Connector-owned: a current canto_ file, or a legacy cmcpro_ file to migrate.
                    if ($image_key !== null && isset($desired[$image_key]) && !isset($existing[$image_key])) {
                        $existing[$image_key] = $k;
                        continue;
                    }
                    $images[$k]['removed'] = 1;
                    $removed_files[] = $image['file'];
                    $is_changed = true;
                    if (isset($tracked[$image['file']])) {
                        $is_replaced = in_array($tracked[$image['file']]['canto_md_id'], $desired_md_ids);
                        $connection->update(
                            $table,
                            [
                                'status' => $is_replaced ? self::STATUS_REPLACED : self::STATUS_REMOVED,
                                'message' => $is_replaced ? 'Image changed in Cmcpro' : 'Image removed from Cmcpro'
                            ],
                            ['id = ?' => $tracked[$image['file']]['id']]
                        );
                        unset($tracked[$image['file']]);
                    }
                }
                foreach ($roles as $attribute) {
                    if (in_array($product->getData($attribute), $removed_files)) {
                        $product->setData($attribute, 'no_selection');
                    }
                }

                foreach ($desired as $asset_key => $item) {
                    // CMP-769 R1: roles are deferred — add the image but do not touch
                    // image/small_image/thumbnail. Only the label (alt text) is applied.
                    $label = isset($item['alt_text']) ? $item['alt_text'] : '';
                    if (isset($existing[$asset_key])) {
                        $k = $existing[$asset_key];
                        if ($label != '' && (!isset($images[$k]['label']) || $images[$k]['label'] != $label)) {
                            $images[$k]['label'] = $label;
                            $is_changed = true;
                        }
                        continue;
                    }

                    // Desired by Canto and previously ADDED, but now missing from the
                    // gallery. Tell a genuine admin deletion apart from an accidental
                    // full-gallery wipe (e.g. a stale product-form Save after an AJAX sync)
                    // by whether any OTHER connector image survived in the gallery:
                    //  - some survived (count($existing) > 0): the admin deleted THIS one on
                    //    purpose — honour it (mark the row REMOVED and prune it from
                    //    canto_multi_img below so it is not re-added).
                    //  - none survived (count($existing) === 0): the whole gallery was wiped,
                    //    not a deletion — SELF-HEAL by re-adding, and never prune
                    //    canto_multi_img (this is what caused the [] data-loss bug).
                    if (isset($tracked_by_asset[$asset_key])) {
                        if (count($existing) > 0) {
                            $gallery_removed_hashes[$asset_key] = true;
                            $connection->update(
                                $table,
                                [
                                    'status' => self::STATUS_REMOVED,
                                    'message' => 'Image removed from product gallery'
                                ],
                                ['id = ?' => $tracked_by_asset[$asset_key]['id']]
                            );
                            continue;
                        }
                        // Full wipe: drop the stale ADDED row (and the in-memory map entry,
                        // so the tracking-insert loop logs a fresh "Image added" row) and
                        // fall through to re-add the image.
                        $connection->delete(
                            $table,
                            ['id = ?' => $tracked_by_asset[$asset_key]['id']]
                        );
                        unset($tracked[$tracked_by_asset[$asset_key]['gallery_file']]);
                    }

                    $content = $this->driverFile->fileGetContents(trim($item['item_url']));
                    $size = getimagesizefromstring($content);
                    if (!$size) {
                        $connection->insert($table, [
                            'product_id' => $id,
                            'sku' => $product->getSku(),
                            'canto_md_id' => isset($item['canto_md_id']) ? $item['canto_md_id'] : '',
                            'item_url' => $item['item_url'],
                            'status' => self::STATUS_FAILED,
                            'message' => 'Downloaded file is not a valid image'
                        ]);
                        continue;
                    }
                    $ext = str_replace('jpeg', 'jpg', explode('/', $size['mime'])[1]);
                    $img_url = $img_dir . 'canto_' . $this->safePart($product->getSku()) . '_' . $asset_key . '.' . $ext;
                    $this->file->write($img_url, $content);

                    $gallery['images'] = $images;
                    $product->setData('media_gallery', $gallery);
                    $product->addImageToMediaGallery($img_url, [], true, false);
                    $gallery = $product->getData('media_gallery');
                    $images = $gallery['images'];
                    if ($label != '') {
                        $images[array_key_last($images)]['label'] = $label;
                    }
                    $is_changed = true;
                }

                if ($is_changed) {
                    $gallery['images'] = $images;
                    $product->setData('media_gallery', $gallery);
                    $product->setStoreId(0);
                    $product->save();
                    $product = $this->productRepository->getById($id, false, 0, true);
                    $gallery = $product->getData('media_gallery');
                    $images = isset($gallery['images']) ? $gallery['images'] : [];
                }

                foreach ($images as $image) {
                    if (!empty($image['removed'])
                        || !preg_match('/^canto_.+_([A-Za-z0-9-]+)\.[^.]+$/', basename($image['file']), $match)
                        || !isset($desired[$match[1]])) {
                        continue;
                    }
                    $item = $desired[$match[1]];
                    // Roles are deferred (R1): track the association without a role.
                    if (!isset($tracked[$image['file']])) {
                        // The image is present in the gallery again, so any stale REMOVED
                        // row for the same asset is now history — drop it so the grid shows
                        // a single current ADDED entry instead of REMOVED + ADDED duplicates.
                        $md = isset($item['canto_md_id']) ? $item['canto_md_id'] : '';
                        if ($md !== '') {
                            $connection->delete($table, [
                                'product_id = ?' => $id,
                                'canto_md_id = ?' => $md,
                                'status = ?' => self::STATUS_REMOVED
                            ]);
                        }
                        $connection->insert($table, [
                            'product_id' => $id,
                            'sku' => $product->getSku(),
                            'canto_md_id' => isset($item['canto_md_id']) ? $item['canto_md_id'] : '',
                            'item_url' => $item['item_url'],
                            'gallery_file' => $image['file'],
                            'value_id' => $image['value_id'],
                            'image_role' => isset($item['image_role']) ? implode(',', (array) $item['image_role']) : '',
                            'status' => self::STATUS_ADDED,
                            'message' => 'Image added in product gallery'
                        ]);
                    }
                }

                // CMP-769: apply Canto image roles (Base/Small/Thumbnail/Swatch) to the
                // product's native role attributes — but ONLY when that role is not already
                // assigned, so a role an admin set by hand (or on a previous sync) is never
                // overwritten. The first Canto image carrying each role wins.
                $roleFiles = [];
                foreach ($images as $image) {
                    if (!empty($image['removed'])
                        || !preg_match('/^canto_.+_([A-Za-z0-9-]+)\.[^.]+$/', basename($image['file']), $rm)
                        || !isset($desired[$rm[1]])) {
                        continue;
                    }
                    $itemRoles = isset($desired[$rm[1]]['image_role']) ? (array) $desired[$rm[1]]['image_role'] : [];
                    foreach ($roles as $roleLabel => $attrCode) {
                        if (!isset($roleFiles[$attrCode]) && in_array($roleLabel, $itemRoles, true)) {
                            $roleFiles[$attrCode] = $image['file'];
                        }
                    }
                }
                $applyRoles = [];
                foreach ($roleFiles as $attrCode => $file) {
                    $cur = $product->getData($attrCode);
                    if ($cur === null || $cur === '' || $cur === 'no_selection') {
                        $applyRoles[$attrCode] = $file;
                    }
                }
                if (!empty($applyRoles)) {
                    // role attrs only (no canto_multi_img) => this nested write is ignored by
                    // the guard at the top, so it does not re-enter the sync.
                    $subject->updateAttributes([$id], $applyRoles, 0);
                }

                // Images the admin deliberately deleted from the gallery (detected above,
                // only when other connector images survived) are dropped from
                // canto_multi_img so they are not treated as "desired" and re-added on the
                // next save. isRunning is still true, so this nested write does not re-enter.
                if (!empty($gallery_removed_hashes)) {
                    $pruned = [];
                    foreach ($img_array as $pruneItem) {
                        if (isset($pruneItem['item_type']) && $pruneItem['item_type'] == 'IMAGE') {
                            $prune_key = $this->safePart($pruneItem['canto_md_id'] ?? '');
                            if (isset($gallery_removed_hashes[$prune_key])) {
                                continue;
                            }
                        }
                        $pruned[] = $pruneItem;
                    }
                    $subject->updateAttributes([$id], ['canto_multi_img' => json_encode($pruned)], 0);
                }

            } catch (\Exception $e) {
                $this->logger->error('Cmcpro gallery sync error for product ' . $id . ': ' . $e->getMessage());
                $connection->insert($table, [
                    'product_id' => $id,
                    'sku' => $product ? $product->getSku() : '',
                    'status' => self::STATUS_FAILED,
                    'message' => $e->getMessage()
                ]);
            }
        }
        $this->isRunning = false;
        return $result;
    }

    /**
     * Whether the URL's host is a Canto host (SSRF allow-list).
     *
     * @param string $url
     * @return bool
     */
    private function isCantoHost($url)
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        $allowed = ['canto.com', 'canto.global', 'canto.de', 'flightbycanto.com', 'cantoflight.com', 'cantodemo.com'];
        foreach ($allowed as $suffix) {
            if ($host === $suffix || substr($host, -(strlen($suffix) + 1)) === '.' . $suffix) {
                return true;
            }
        }
        return false;
    }
}