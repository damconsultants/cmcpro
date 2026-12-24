<?php
namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

/**
 * Streams a Canto asset preview through the server so the admin can see a
 * thumbnail for assets whose preview URL is not directly loadable in an <img>
 * (hot-link/referrer protected or auth-gated). The access token, when supplied,
 * is sent as an Authorization header server-side - it never lands in a URL.
 */
class PreviewProxy extends \Magento\Backend\App\Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::import';

    /**
     * Supported image types mapped to the content-type sent back to the browser
     */
    private const ALLOWED_TYPES = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG  => 'image/png',
        IMAGETYPE_GIF  => 'image/gif',
        IMAGETYPE_WEBP => 'image/webp',
        IMAGETYPE_BMP  => 'image/bmp',
    ];

    /**
     * @var \Magento\Framework\Controller\Result\RawFactory
     */
    protected $resultRawFactory;
    /**
     * @var \Magento\Framework\Filesystem\Driver\File
     */
    protected $driverFile;
    /**
     * @var \Psr\Log\LoggerInterface
     */
    protected $logger;

    /**
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Magento\Framework\Controller\Result\RawFactory $resultRawFactory
     * @param \Magento\Framework\Filesystem\Driver\File $driverFile
     * @param \Psr\Log\LoggerInterface $logger
     */
    public function __construct(
        \Magento\Backend\App\Action\Context $context,
        \Magento\Framework\Controller\Result\RawFactory $resultRawFactory,
        \Magento\Framework\Filesystem\Driver\File $driverFile,
        \Psr\Log\LoggerInterface $logger
    ) {
        $this->resultRawFactory = $resultRawFactory;
        $this->driverFile = $driverFile;
        $this->logger = $logger;
        parent::__construct($context);
    }

    /**
     * Execute
     *
     * @return \Magento\Framework\Controller\Result\Raw
     */
    public function execute()
    {
        $result = $this->resultRawFactory->create();
        $url = trim((string) $this->getRequest()->getParam('url'));
        $token = trim((string) $this->getRequest()->getParam('token'));
        $tokenType = trim((string) $this->getRequest()->getParam('token_type'));
        if ($tokenType === '') {
            $tokenType = 'Bearer';
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        // SSRF guard: only fetch http(s) Canto hosts.
        if (!in_array($scheme, ['http', 'https'], true) || !$this->isCantoHost($url)) {
            return $result->setHttpResponseCode(400)->setContents('');
        }

        try {
            // Plain fetch is the proven path in the web/fpm context (same call the
            // importer uses). Only add a stream context when a token must be sent.
            if ($token !== '') {
                // phpcs:ignore Magento2.Functions.DiscouragedFunction
                $context = stream_context_create([
                    'http' => [
                        'header' => 'Authorization: ' . $tokenType . ' ' . $token,
                        'timeout' => 20,
                    ],
                ]);
                $body = $this->driverFile->fileGetContents($url, null, $context);
            } else {
                $body = $this->driverFile->fileGetContents($url);
            }
            // phpcs:ignore Magento2.Functions.DiscouragedFunction, Generic.PHP.NoSilencedErrors
            $info = (is_string($body) && $body !== '') ? @getimagesizefromstring($body) : false;
            // Fall back to a plain (token-less) fetch if the token path didn't yield an image.
            if (($info === false || !isset(self::ALLOWED_TYPES[$info[2]])) && $token !== '') {
                $body = $this->driverFile->fileGetContents($url);
                // phpcs:ignore Magento2.Functions.DiscouragedFunction, Generic.PHP.NoSilencedErrors
                $info = (is_string($body) && $body !== '') ? @getimagesizefromstring($body) : false;
            }
            if ($info === false || !isset(self::ALLOWED_TYPES[$info[2]])) {
                return $result->setHttpResponseCode(404)->setContents('');
            }
            return $result
                ->setHeader('Content-Type', self::ALLOWED_TYPES[$info[2]])
                ->setHeader('Cache-Control', 'private, max-age=300')
                ->setContents($body);
        } catch (\Throwable $e) {
            $this->logger->warning('Cmcpro preview proxy failed: ' . $e->getMessage());
            return $result->setHttpResponseCode(404)->setContents('');
        }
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
