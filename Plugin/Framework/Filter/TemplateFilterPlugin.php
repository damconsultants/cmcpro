<?php
/**
 * DamConsultants_Cmcpro
 *
 * Rewrites Canto (Cmcpro) /direct/ asset URLs embedded in rendered content
 * (CMS pages/blocks, product & category descriptions, PageBuilder content) to a
 * locally cached copy, so they load in the storefront browser. Canto /direct/
 * URLs are hot-link protected and fail cross-origin in a browser; AssetCache
 * fetches them server-side once and serves a local pub/media copy thereafter.
 *
 * Only image assets are localised (AssetCache validates content-type and returns
 * the original URL for anything it can't fetch/cache, e.g. auth-gated video
 * files), so <video> posters get fixed while leaving other URLs untouched.
 *
 * Registered on the base Magento\Framework\Filter\Template so every content
 * filter subclass (CMS, catalog) is covered by one declaration. Frontend only.
 */

namespace DamConsultants\Cmcpro\Plugin\Framework\Filter;

use DamConsultants\Cmcpro\Model\AssetCache;
use Magento\Framework\Filter\Template;

class TemplateFilterPlugin
{
    /**
     * @var AssetCache
     */
    private $assetCache;

    /**
     * @param AssetCache $assetCache
     */
    public function __construct(AssetCache $assetCache)
    {
        $this->assetCache = $assetCache;
    }

    /**
     * Rewrite embedded Canto image URLs to local cached copies
     *
     * @param Template $subject
     * @param string $result
     * @return string
     */
    public function afterFilter(Template $subject, $result)
    {
        if (!is_string($result) || $result === '' || stripos($result, 'canto') === false) {
            return $result;
        }

        return preg_replace_callback(
            '#https?://[^\s"\'<>()\\\\]*canto[^\s"\'<>()\\\\]*#i',
            function ($matches) {
                $raw = html_entity_decode($matches[0], ENT_QUOTES | ENT_HTML5);
                $local = $this->assetCache->getLocalUrl($raw);
                // Only swap when AssetCache actually produced a local copy.
                return ($local !== $raw && $local !== $matches[0]) ? $local : $matches[0];
            },
            $result
        );
    }
}
