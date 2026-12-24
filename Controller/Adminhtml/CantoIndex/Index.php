<?php
/**
 * DamConsultants
 *
 * DamConsultants_Cmcpro
 */

namespace DamConsultants\Cmcpro\Controller\Adminhtml\CantoIndex;

use DamConsultants\Cmcpro\Helper\Data;
use Laminas\Uri\UriFactory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\MediaGallerySynchronizationApi\Api\SynchronizeInterface;

class Index extends Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::import';

    /**
     * Allowed image file extensions
     */
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp'];

    /**
     * @var Data
     */
    protected $b_datahelper;

    /**
     * @var File
     */
    protected $file;

    /**
     * @var Filesystem
     */
    protected $filesystem;

    /**
     * @var SynchronizeInterface
     */
    protected $synchronize;

    /**
     * @var CurlFactory
     */
    protected $curlFactory;

    /**
     * @var JsonFactory
     */
    protected $resultJsonFactory;

    /**
     * Constructor
     *
     * @param Context $context
     * @param File $file
     * @param Filesystem $filesystem
     * @param Data $cantoData
     * @param SynchronizeInterface $synchronize
     * @param CurlFactory $curlFactory
     * @param JsonFactory $resultJsonFactory
     */
    public function __construct(
        Context $context,
        File $file,
        Filesystem $filesystem,
        Data $cantoData,
        SynchronizeInterface $synchronize,
        CurlFactory $curlFactory,
        JsonFactory $resultJsonFactory
    ) {
        $this->b_datahelper = $cantoData;
        $this->file = $file;
        $this->filesystem = $filesystem;
        $this->synchronize = $synchronize;
        $this->curlFactory = $curlFactory;
        $this->resultJsonFactory = $resultJsonFactory;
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
        $res_array = [
            "status"  => 0,
            "data"    => [],
            "message" => "Something went wrong. Please try again. | please logout and login again"
        ];

        $img_data_post = $this->getRequest()->getPost("img_data");
        $dir_path_post = $this->getRequest()->getPost("dir_path");
        $canto_token = (string) $this->getRequest()->getPost("canto_token");
        $canto_token_type = (string) $this->getRequest()->getPost("canto_token_type");

        if (!$this->getRequest()->isAjax()) {
            $res_array["message"] = "Invalid request.";
            return $result->setData($res_array);
        }

        if (!isset($img_data_post) || !is_array($img_data_post) || count($img_data_post) <= 0) {
            $res_array["message"] = "No images selected.";
            return $result->setData($res_array);
        }

        if (!isset($dir_path_post) || empty($dir_path_post)) {
            $res_array["message"] = "Directory path missing.";
            return $result->setData($res_array);
        }

        $dir_path = $this->sanitizeDirPath((string) $dir_path_post);
        if ($dir_path === null) {
            $res_array["message"] = "Invalid directory path.";
            return $result->setData($res_array);
        }

        try {
            $mediaDirectory = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            $base_dir = 'wysiwyg' . ($dir_path !== '' ? '/' . $dir_path : '');
            if (!$mediaDirectory->isExist($base_dir)) {
                $mediaDirectory->create($base_dir);
            }

            $syncPaths = [];
            foreach ($img_data_post as $item) {
                $item_url = trim((string) $item);
                $item_url = str_replace(['?undefined', '&undefined'], '', $item_url);
                if (empty($item_url) || !$this->isAllowedUrl($item_url)) {
                    continue;
                }

                $basename = $this->getBasenameFromUrl($item_url);
                $item_url = preg_replace('/[?&]magento_name=[^&]*$/', '', $item_url);

                // Cmcpro /direct/ URLs require authentication; the access token
                // lives only in the browser, so it is forwarded in the POST body
                // and sent as an Authorization header (never appended to the URL).
                $token = $this->isCantoHost($item_url) ? $canto_token : '';
                $download = $this->downloadFile($item_url, $token, $canto_token_type);
                if ($download === null
                    || strpos($download['content_type'], 'image/') !== 0
                    || !$this->isImageContent($download['body'])
                ) {
                    continue;
                }

                $fileInfo = $this->file->getPathInfo($basename);
                $extension = strtolower((string) ($fileInfo['extension'] ?? ''));
                if ($extension === '') {
                    $extension = $this->getExtensionFromContentType($download['content_type']);
                    $basename .= '.' . $extension;
                }
                if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                    continue;
                }

                $file_name = strtolower($basename);
                $img_path = $base_dir . '/' . $file_name;

                $mediaDirectory->writeFile($img_path, $download['body']);

                $syncPaths[] = $img_path;
            }

            if (empty($syncPaths)) {
                $res_array["message"] = "Could not download the selected images from Cmcpro. "
                    . "Please make sure you are still logged in to Cmcpro and try again.";
                return $result->setData($res_array);
            }
            $res_array["status"] = 1;
            $res_array["message"] = "Assets uploaded successfully.";
            try {
                $this->synchronize->execute($syncPaths);
            } catch (\Exception $e) {
                $res_array["message"] .= " " . $e->getMessage();
            }
        } catch (\Exception $e) {
            $res_array["status"] = 0;
            $res_array["message"] = $e->getMessage();
        }

        return $result->setData($res_array);
    }

    /**
     * Sanitize the requested directory path so it stays under pub/media/wysiwyg
     *
     * @param string $dir_path
     * @return string|null normalized relative path or null when invalid
     */
    private function sanitizeDirPath(string $dir_path): ?string
    {
        $dir_path = str_replace('\\', '/', $dir_path);
        $dir_path = trim($dir_path, '/');
        if ($dir_path === '') {
            return '';
        }
        $safe_segments = [];
        foreach (explode('/', $dir_path) as $segment) {
            $segment = trim($segment);
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..' || strpos($segment, '..') !== false) {
                return null;
            }
            $segment = preg_replace('/[^A-Za-z0-9\-\_\. ]/', '_', $segment);
            $safe_segments[] = $segment;
        }
        return implode('/', $safe_segments);
    }

    /**
     * Only allow http/https download URLs that point at a Canto host.
     *
     * The host allow-list (isCantoHost) is enforced here, before the server
     * fetches the URL, to prevent SSRF: without it a backend user could make the
     * server request arbitrary internal/external hosts via the img_data payload.
     *
     * @param string $url
     * @return bool
     */
    private function isAllowedUrl(string $url): bool
    {
        $scheme = '';
        try {
            $uri = UriFactory::factory($url);
            $scheme = strtolower((string) $uri->getScheme());
        } catch (\Exception $e) {
            return false;
        }
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        return $this->isCantoHost($url);
    }

    /**
     * Confirm the downloaded bytes are a real image
     *
     * @param string $body
     * @return bool
     */
    private function isImageContent(string $body): bool
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction, Generic.PHP.NoSilencedErrors
        return @getimagesizefromstring($body) !== false;
    }

    /**
     * Build a safe file basename from a URL
     *
     * @param string $url
     * @return string
     */
    private function getBasenameFromUrl(string $url): string
    {
        $path = '';
        try {
            $uri = UriFactory::factory($url);
            $path = (string) $uri->getPath();
            $query = $uri->getQueryAsArray();
            if (!empty($query['magento_name'])) {
                $path = (string) $query['magento_name'];
            }
        } catch (\Exception $e) {
            $path = '';
        }

        $fileInfo = $this->file->getPathInfo($path);
        $basename = $fileInfo['basename'] ?? '';

        if (empty($basename)) {
            $basename = uniqid() . '.jpg';
        }

        $basename = urldecode($basename);
        $basename = str_replace(['\\', '/'], '_', $basename);

        return preg_replace('/[^A-Za-z0-9\-\_\.]/', '_', $basename);
    }

    /**
     * Only forward the Cmcpro access token to Cmcpro-owned hosts
     *
     * @param string $url
     * @return bool
     */
    private function isCantoHost(string $url): bool
    {
        $host = '';
        try {
            $uri = UriFactory::factory($url);
            $host = strtolower((string) $uri->getHost());
        } catch (\Exception $e) {
            return false;
        }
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

    /**
     * Download a remote file using Magento's HTTP client
     *
     * @param string $url
     * @param string $token
     * @param string $tokenType
     * @return array|null ['body' => string, 'content_type' => string] or null on failure
     */
    private function downloadFile(string $url, string $token = '', string $tokenType = ''): ?array
    {
        $curl = $this->curlFactory->create();
        $curl->setTimeout(60);
        $curl->setOption(CURLOPT_FOLLOWLOCATION, true);
        $curl->setOption(CURLOPT_MAXREDIRS, 5);
        $curl->setOption(CURLOPT_SSL_VERIFYPEER, true);
        $curl->setOption(CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        $curl->setOption(CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);

        if ($token !== '') {
            $type = $tokenType !== '' ? $tokenType : 'Bearer';
            $curl->addHeader('Authorization', $type . ' ' . $token);
        }

        try {
            $curl->get($url);
        } catch (\Exception $e) {
            return null;
        }

        $body = $curl->getBody();
        if ($curl->getStatus() >= 400 || empty($body)) {
            return null;
        }

        $contentType = '';
        foreach ($curl->getHeaders() as $name => $value) {
            if (strtolower((string) $name) === 'content-type') {
                $contentType = is_array($value) ? (string) end($value) : (string) $value;
                break;
            }
        }

        return [
            'body'         => $body,
            'content_type' => strtolower($contentType),
        ];
    }

    /**
     * Map a Content-Type header to a file extension
     *
     * @param string $contentType
     * @return string
     */
    private function getExtensionFromContentType(string $contentType): string
    {
        if (strpos($contentType, 'png') !== false) {
            return 'png';
        }
        if (strpos($contentType, 'gif') !== false) {
            return 'gif';
        }
        if (strpos($contentType, 'webp') !== false) {
            return 'webp';
        }
        if (strpos($contentType, 'avif') !== false) {
            return 'avif';
        }
        if (strpos($contentType, 'bmp') !== false) {
            return 'bmp';
        }
        return 'jpg';
    }

    /**
     * Load Credential
     *
     * @return void
     */
    public function loadcredential()
    {
        $this->b_datahelper->getLoadCredential();
    }
}
