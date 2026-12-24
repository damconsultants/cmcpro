<?php
/**
 * DamConsultants_Cmcpro
 *
 * Caches remote Canto (Cmcpro) asset URLs as local files under pub/media so they
 * render in the storefront browser. Canto /direct/ URLs are hot-link/referrer
 * protected: they load fine server-side but fail in a browser <img>/<video> from
 * another origin. This service fetches the asset server-side (SSRF-guarded to
 * Canto hosts) on first use, stores it under pub/media/cmcpro_cache, and returns
 * the local media URL. Subsequent requests serve the cached file directly.
 *
 * Portable: no site-specific host is hard-coded. The Canto host allow-list and
 * Magento's media filesystem/URL APIs make this work on any install.
 */

namespace DamConsultants\Cmcpro\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class AssetCache
{
    /**
     * Media-relative directory the cached assets live in
     */
    public const CACHE_DIR = 'cmcpro_cache';

    /**
     * Media-relative directory cached videos live in
     */
    public const VIDEO_DIR = 'cmcpro_videos';

    /**
     * Media-relative directory downloaded documents live in (Mirasvit attachment path)
     */
    public const DOC_DIR = 'attachment/attachment';

    /**
     * CMP-769 R3 document download size cap (bytes)
     */
    private const MAX_DOC_BYTES = 52428800;   // 50 MB

    /**
     * CMP-769 R3 download size caps (bytes): refuse anything larger
     */
    private const MAX_IMAGE_BYTES = 26214400;   // 25 MB
    private const MAX_VIDEO_BYTES = 524288000;   // 500 MB

    /**
     * Accepted video content-types mapped to a file extension
     */
    private const VIDEO_EXTENSIONS = [
        'video/mp4'       => 'mp4',
        'video/webm'      => 'webm',
        'video/ogg'       => 'ogv',
        'video/quicktime' => 'mov',
        'video/x-m4v'     => 'm4v',
    ];

    /**
     * Content-type prefix -> file extension
     */
    private const IMAGE_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/jpg'  => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
        'image/bmp'  => 'bmp',
    ];

    /**
     * Extensions we probe for an already-cached copy
     */
    private const KNOWN_EXTENSIONS = ['jpg', 'png', 'gif', 'webp', 'avif', 'bmp'];

    /**
     * @var Filesystem
     */
    private $filesystem;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var CurlFactory
     */
    private $curlFactory;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var DownloadGuard
     */
    private $downloadGuard;

    /**
     * Per-request memo: remote url => resolved url
     *
     * @var array
     */
    private $runtimeCache = [];

    /**
     * @param Filesystem $filesystem
     * @param StoreManagerInterface $storeManager
     * @param CurlFactory $curlFactory
     * @param LoggerInterface $logger
     * @param DownloadGuard|null $downloadGuard
     */
    public function __construct(
        Filesystem $filesystem,
        StoreManagerInterface $storeManager,
        CurlFactory $curlFactory,
        LoggerInterface $logger,
        DownloadGuard $downloadGuard
    ) {
        $this->filesystem = $filesystem;
        $this->storeManager = $storeManager;
        $this->curlFactory = $curlFactory;
        $this->logger = $logger;
        $this->downloadGuard = $downloadGuard;
    }

    /**
     * Return a browser-loadable URL for a (possibly remote Canto) image URL.
     *
     * Non-Canto URLs are returned unchanged. On any download/validation failure
     * the original URL is returned so behaviour never gets worse than before.
     *
     * @param string $remoteUrl
     * @param string $token optional Canto access token (sent as Authorization)
     * @param string $tokenType
     * @return string
     */
    public function getLocalUrl($remoteUrl, $token = '', $tokenType = '')
    {
        $remoteUrl = trim((string) $remoteUrl);
        if ($remoteUrl === '' || !$this->downloadGuard->isAllowedUrl($remoteUrl)) {
            return $remoteUrl;
        }
        if (isset($this->runtimeCache[$remoteUrl])) {
            return $this->runtimeCache[$remoteUrl];
        }

        try {
            $mediaDir = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            $hash = sha1($remoteUrl);
            $relDir = self::CACHE_DIR . '/' . substr($hash, 0, 2);

            // Already cached?
            foreach (self::KNOWN_EXTENSIONS as $ext) {
                $rel = $relDir . '/' . $hash . '.' . $ext;
                if ($mediaDir->isExist($rel)) {
                    return $this->runtimeCache[$remoteUrl] = $this->toMediaUrl($rel);
                }
            }

            $download = $this->download($remoteUrl, (string) $token, (string) $tokenType);
            if ($download === null
                || !isset(self::IMAGE_EXTENSIONS[$download['content_type']])
                || $this->downloadGuard->exceedsMaxSize(strlen($download['body']), self::MAX_IMAGE_BYTES)
                // phpcs:ignore Magento2.Functions.DiscouragedFunction, Generic.PHP.NoSilencedErrors
                || @getimagesizefromstring($download['body']) === false
            ) {
                return $this->runtimeCache[$remoteUrl] = $remoteUrl;
            }

            $rel = $relDir . '/' . $hash . '.' . self::IMAGE_EXTENSIONS[$download['content_type']];
            if (!$mediaDir->isExist($relDir)) {
                $mediaDir->create($relDir);
            }
            $mediaDir->writeFile($rel, $download['body']);

            return $this->runtimeCache[$remoteUrl] = $this->toMediaUrl($rel);
        } catch (\Throwable $e) {
            $this->logger->warning('Cmcpro asset cache failed: ' . $e->getMessage());
            return $this->runtimeCache[$remoteUrl] = $remoteUrl;
        }
    }

    /**
     * Return a browser-playable URL for a (possibly remote Canto) video URL.
     *
     * Canto's public /play derivative is downloadable server-side without a token,
     * so synced videos can be cached locally and served as a same-origin <video>.
     * Non-Canto URLs and failures return the original URL unchanged (graceful).
     *
     * The file is streamed straight to disk (no memory buffering) so large videos
     * don't blow the memory limit.
     *
     * @param string $remoteUrl
     * @return string
     */
    public function getLocalVideoUrl($remoteUrl)
    {
        $remoteUrl = trim((string) $remoteUrl);
        if ($remoteUrl === '' || !$this->downloadGuard->isAllowedUrl($remoteUrl)) {
            return $remoteUrl;
        }
        if (isset($this->runtimeCache[$remoteUrl])) {
            return $this->runtimeCache[$remoteUrl];
        }

        try {
            $mediaDir = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            $hash = sha1($remoteUrl);
            $relDir = self::VIDEO_DIR . '/' . substr($hash, 0, 2);

            foreach (self::VIDEO_EXTENSIONS as $ext) {
                $rel = $relDir . '/' . $hash . '.' . $ext;
                if ($mediaDir->isExist($rel)) {
                    return $this->runtimeCache[$remoteUrl] = $this->toMediaUrl($rel);
                }
            }

            if (!$mediaDir->isExist($relDir)) {
                $mediaDir->create($relDir);
            }
            $tmpRel = $relDir . '/' . $hash . '.part';
            $contentType = $this->streamDownload($remoteUrl, $mediaDir->getAbsolutePath($tmpRel));
            $tmpSize = $mediaDir->isExist($tmpRel) ? (int) $mediaDir->stat($tmpRel)['size'] : 0;
            if ($contentType === null
                || !isset(self::VIDEO_EXTENSIONS[$contentType])
                || $this->downloadGuard->exceedsMaxSize($tmpSize, self::MAX_VIDEO_BYTES)
            ) {
                if ($mediaDir->isExist($tmpRel)) {
                    $mediaDir->delete($tmpRel);
                }
                return $this->runtimeCache[$remoteUrl] = $remoteUrl;
            }

            $rel = $relDir . '/' . $hash . '.' . self::VIDEO_EXTENSIONS[$contentType];
            $mediaDir->renameFile($tmpRel, $rel);

            return $this->runtimeCache[$remoteUrl] = $this->toMediaUrl($rel);
        } catch (\Throwable $e) {
            $this->logger->warning('Cmcpro video cache failed: ' . $e->getMessage());
            return $this->runtimeCache[$remoteUrl] = $remoteUrl;
        }
    }

    /**
     * Download a Canto document to pub/media/attachment/attachment/ under the given
     * file name and return its local media URL. The file name is the CMP-769
     * convention ({assetId}_{SKU}_{assetType}_{filename}); it is sanitised here.
     * Non-Canto URLs and any failure return the original URL unchanged (graceful).
     *
     * @param string $remoteUrl
     * @param string $fileName desired local file name (with .pdf)
     * @return string
     */
    public function getLocalDocUrl($remoteUrl, $fileName)
    {
        $remoteUrl = trim((string) $remoteUrl);
        if ($remoteUrl === '' || !$this->downloadGuard->isAllowedUrl($remoteUrl)) {
            return $remoteUrl;
        }
        $safeName = $this->downloadGuard->safeFilename($fileName);
        if ($safeName === '') {
            return $remoteUrl;
        }
        $rel = self::DOC_DIR . '/' . $safeName;
        $cacheKey = $remoteUrl . '|' . $safeName;
        if (isset($this->runtimeCache[$cacheKey])) {
            return $this->runtimeCache[$cacheKey];
        }

        try {
            $mediaDir = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            if ($mediaDir->isExist($rel)) {
                return $this->runtimeCache[$cacheKey] = $this->toMediaUrl($rel);
            }
            if (!$mediaDir->isExist(self::DOC_DIR)) {
                $mediaDir->create(self::DOC_DIR);
            }
            $tmpRel = $rel . '.part';
            $contentType = $this->streamDownload($remoteUrl, $mediaDir->getAbsolutePath($tmpRel));
            $tmpSize = $mediaDir->isExist($tmpRel) ? (int) $mediaDir->stat($tmpRel)['size'] : 0;
            if ($contentType === null
                || strpos($contentType, 'pdf') === false
                || $this->downloadGuard->exceedsMaxSize($tmpSize, self::MAX_DOC_BYTES)
            ) {
                if ($mediaDir->isExist($tmpRel)) {
                    $mediaDir->delete($tmpRel);
                }
                return $this->runtimeCache[$cacheKey] = $remoteUrl;
            }
            $mediaDir->renameFile($tmpRel, $rel);

            return $this->runtimeCache[$cacheKey] = $this->toMediaUrl($rel);
        } catch (\Throwable $e) {
            $this->logger->warning('Cmcpro document cache failed: ' . $e->getMessage());
            return $this->runtimeCache[$cacheKey] = $remoteUrl;
        }
    }

    /**
     * Stream a remote file straight to disk; returns its content-type or null
     *
     * @param string $url
     * @param string $destAbsolutePath
     * @return string|null lowercased content-type (no charset) or null on failure
     */
    private function streamDownload($url, $destAbsolutePath)
    {
        // phpcs:disable Magento2.Functions.DiscouragedFunction, Generic.PHP.NoSilencedErrors
        $fp = @fopen($destAbsolutePath, 'wb');
        if ($fp === false) {
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE            => $fp,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 5,
            CURLOPT_SSL_VERIFYPEER  => true,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT  => 15,
            CURLOPT_TIMEOUT         => 300,
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        fclose($fp);
        // phpcs:enable Magento2.Functions.DiscouragedFunction

        if ($status >= 400) {
            return null;
        }
        return strtolower(trim(explode(';', $contentType)[0]));
    }

    /**
     * Build the public media URL for a media-relative path
     *
     * @param string $relativePath
     * @return string
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    private function toMediaUrl($relativePath)
    {
        $base = $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
        return rtrim($base, '/') . '/' . ltrim($relativePath, '/');
    }

    /**
     * Download a remote file server-side
     *
     * @param string $url
     * @param string $token
     * @param string $tokenType
     * @return array|null ['body' => string, 'content_type' => string] or null on failure
     */
    private function download($url, $token = '', $tokenType = '')
    {
        $curl = $this->curlFactory->create();
        $curl->setTimeout(30);
        $curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $curl->setOption(CURLOPT_MAXREDIRS, 5);
        $curl->setOption(CURLOPT_SSL_VERIFYPEER, true);
        $curl->setOption(CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        $curl->setOption(CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        if ($token !== '') {
            $curl->addHeader('Authorization', ($tokenType !== '' ? $tokenType : 'Bearer') . ' ' . $token);
        }

        try {
            $curl->get($url);
        } catch (\Exception $e) {
            return null;
        }

        $body = $curl->getBody();
        if ($curl->getStatus() >= 400 || $body === '' || $body === null) {
            return null;
        }

        $contentType = '';
        foreach ($curl->getHeaders() as $name => $value) {
            if (strtolower((string) $name) === 'content-type') {
                $contentType = is_array($value) ? (string) end($value) : (string) $value;
                break;
            }
        }
        // Strip any "; charset=..." suffix
        $contentType = strtolower(trim(explode(';', $contentType)[0]));

        return ['body' => $body, 'content_type' => $contentType];
    }
}
