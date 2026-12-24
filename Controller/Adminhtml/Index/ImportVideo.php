<?php
/**
 * DamConsultants_Cmcpro
 *
 * Downloads a Canto (Cmcpro) video to local media so it plays in the storefront.
 * Canto /direct/video/.../origin URLs are auth-gated and hot-link protected: they
 * won't play in a browser <video> from another origin. The access token is only
 * available in the browser during import, so it is forwarded in the POST body and
 * sent as an Authorization header server-side (never placed in a URL).
 *
 * The file is streamed straight to disk (CURLOPT_FILE) rather than buffered in
 * PHP memory, so large videos don't blow the memory limit.
 */

namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use DamConsultants\Cmcpro\Model\DownloadGuard;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Filesystem;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class ImportVideo extends Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::import';

    /**
     * Media-relative directory for downloaded videos
     */
    private const CACHE_DIR = 'cmcpro_videos';

    /**
     * CMP-769 R3 download size cap (bytes)
     */
    private const MAX_VIDEO_BYTES = 524288000;   // 500 MB

    /**
     * Accepted video content-types mapped to a file extension
     */
    private const ALLOWED_VIDEO = [
        'video/mp4'       => 'mp4',
        'video/webm'      => 'webm',
        'video/ogg'       => 'ogv',
        'video/quicktime' => 'mov',
        'video/x-m4v'     => 'm4v',
    ];

    /**
     * @var JsonFactory
     */
    private $resultJsonFactory;

    /**
     * @var Filesystem
     */
    private $filesystem;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var DownloadGuard
     */
    private $downloadGuard;

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param Filesystem $filesystem
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     * @param DownloadGuard|null $downloadGuard
     */
    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        Filesystem $filesystem,
        StoreManagerInterface $storeManager,
        LoggerInterface $logger,
        DownloadGuard $downloadGuard
    ) {
        $this->resultJsonFactory = $resultJsonFactory;
        $this->filesystem = $filesystem;
        $this->storeManager = $storeManager;
        $this->logger = $logger;
        $this->downloadGuard = $downloadGuard;
        parent::__construct($context);
    }

    /**
     * Execute
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        $response = ['status' => 0, 'url' => '', 'message' => 'Could not import the video.'];

        if (!$this->getRequest()->isAjax()) {
            $response['message'] = 'Invalid request.';
            return $result->setData($response);
        }

        $url = trim((string) $this->getRequest()->getPost('url'));
        $token = trim((string) $this->getRequest()->getPost('token'));
        $tokenType = trim((string) $this->getRequest()->getPost('token_type')) ?: 'Bearer';

        if (!$this->downloadGuard->isAllowedUrl($url)) {
            $response['message'] = 'Invalid video URL.';
            return $result->setData($response);
        }

        try {
            $mediaDir = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            $hash = sha1($url);
            $relDir = self::CACHE_DIR . '/' . substr($hash, 0, 2);

            // Already downloaded?
            foreach (self::ALLOWED_VIDEO as $ext) {
                $rel = $relDir . '/' . $hash . '.' . $ext;
                if ($mediaDir->isExist($rel)) {
                    $response['status'] = 1;
                    $response['url'] = $this->toMediaUrl($rel);
                    $response['message'] = 'Video already imported.';
                    return $result->setData($response);
                }
            }

            if (!$mediaDir->isExist($relDir)) {
                $mediaDir->create($relDir);
            }
            $tmpRel = $relDir . '/' . $hash . '.part';
            $tmpAbs = $mediaDir->getAbsolutePath($tmpRel);

            $contentType = $this->streamDownload($url, $tokenType, $token, $tmpAbs);
            $tmpSize = $mediaDir->isExist($tmpRel) ? (int) $mediaDir->stat($tmpRel)['size'] : 0;
            if ($contentType === null
                || !isset(self::ALLOWED_VIDEO[$contentType])
                || $this->downloadGuard->exceedsMaxSize($tmpSize, self::MAX_VIDEO_BYTES)
            ) {
                if ($mediaDir->isExist($tmpRel)) {
                    $mediaDir->delete($tmpRel);
                }
                $response['message'] = 'Could not download the video from Cmcpro. '
                    . 'Please make sure you are still logged in to Cmcpro and try again.';
                return $result->setData($response);
            }

            $rel = $relDir . '/' . $hash . '.' . self::ALLOWED_VIDEO[$contentType];
            $mediaDir->renameFile($tmpRel, $rel);

            $response['status'] = 1;
            $response['url'] = $this->toMediaUrl($rel);
            $response['message'] = 'Video imported successfully.';
        } catch (\Throwable $e) {
            $this->logger->warning('Cmcpro video import failed: ' . $e->getMessage());
            $response['message'] = $e->getMessage();
        }

        return $result->setData($response);
    }

    /**
     * Stream a remote file straight to disk; returns its content-type or null
     *
     * @param string $url
     * @param string $tokenType
     * @param string $token
     * @param string $destAbsolutePath
     * @return string|null lowercased content-type (no charset) or null on failure
     */
    private function streamDownload($url, $tokenType, $token, $destAbsolutePath)
    {
        // phpcs:disable Magento2.Functions.DiscouragedFunction, Generic.PHP.NoSilencedErrors
        $fp = @fopen($destAbsolutePath, 'wb');
        if ($fp === false) {
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE           => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => 300,
            CURLOPT_HTTPHEADER     => $token !== '' ? ['Authorization: ' . $tokenType . ' ' . $token] : [],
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
}
