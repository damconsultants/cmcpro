<?php
/**
 * DamConsultants_Cmcpro
 *
 * Downloads a Canto image to local media and returns its local URL, for inserting
 * into a WYSIWYG content field (Short Description / Description). A raw Canto
 * /direct/ URL is both hot-link protected (fails in the browser) and stripped by
 * the editor on save; a local same-origin image is kept and loads fine.
 */

namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use DamConsultants\Cmcpro\Model\AssetCache;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;

class ContentImage extends Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::import';

    /**
     * @var JsonFactory
     */
    private $resultJsonFactory;

    /**
     * @var AssetCache
     */
    private $assetCache;

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param AssetCache $assetCache
     */
    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        AssetCache $assetCache
    ) {
        $this->resultJsonFactory = $resultJsonFactory;
        $this->assetCache = $assetCache;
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
        $url = trim((string) $this->getRequest()->getPost('url'));
        $token = trim((string) $this->getRequest()->getPost('token'));
        $tokenType = trim((string) $this->getRequest()->getPost('token_type'));

        if ($url === '') {
            return $result->setData(['status' => 0, 'url' => '']);
        }
        // AssetCache downloads to pub/media (SSRF-guarded to Canto hosts) and returns
        // the local URL; on any failure it returns the original URL unchanged.
        $localUrl = $this->assetCache->getLocalUrl($url, $token, $tokenType);

        return $result->setData(['status' => 1, 'url' => $localUrl]);
    }
}
