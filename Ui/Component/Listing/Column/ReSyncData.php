<?php
namespace DamConsultants\Cmcpro\Ui\Component\Listing\Column;

use Exception;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\CantoSycDataCollectionFactory;

class ReSyncData extends \Magento\Ui\Component\Listing\Columns\Column
{
    /**
     * @var $urlBuilder
     */
    protected $urlBuilder;
    /**
     * @var $_resource
     */
    protected $_resource;
    /**
     * @var $cantoSycDataFactory
     */
    protected $cantoSycDataFactory;
    /**
     * @var $_productRepository
     */
    protected $_productRepository;
     /**
      * @var cantoSycDataCollectionFactory
      */
    protected $cantoSycDataCollectionFactory;
    /**
     * Closed constructor.
     *
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param \Magento\Catalog\Model\ProductRepository $productRepository
     * @param \DamConsultants\Cmcpro\Model\CantoSycDataFactory $CantoSycDataFactory
     * @param CantoSycDataCollectionFactory $cantoSycDataCollectionFactory
     * @param \Magento\Framework\App\ResourceConnection $resource
     * @param UrlInterface $urlBuilder
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        \Magento\Catalog\Model\ProductRepository $productRepository,
        \DamConsultants\Cmcpro\Model\CantoSycDataFactory $CantoSycDataFactory,
        CantoSycDataCollectionFactory $cantoSycDataCollectionFactory,
        \Magento\Framework\App\ResourceConnection $resource,
        UrlInterface $urlBuilder,
        array $components = [],
        array $data = []
    ) {
        $this->urlBuilder = $urlBuilder;
        $this->_resource = $resource;
        $this->cantoSycDataFactory = $CantoSycDataFactory;
        $this->_productRepository = $productRepository;
        $this->cantoSycDataCollectionFactory = $cantoSycDataCollectionFactory;
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }
    /**
     * Prepare Data Source
     *
     * @param array $dataSource
     * @return array
     */
    public function prepareDataSource(array $dataSource)
    {
        if (isset($dataSource['data']['items'])) {
            foreach ($dataSource['data']['items'] as &$item) {
                if (!isset($item['sku'])) {
                    continue;
                }
                $sku = $item["sku"];
                try {
                    $_product = $this->_productRepository->get($sku);
                    $product_canto_cron_val = $_product->getCantoCronSync();
                    if (isset($item['id'])) {
                        $viewUrlPath = $this->getData('config/viewUrlPath');
                        $urlEntityParamName = $this->getData('config/urlEntityParamName');
                        if ($item['media_id'] == null && $product_canto_cron_val != null) {
                            $item[$this->getData('name')] = [
                                'view' => [
                                    'href' => $this->urlBuilder->getUrl(
                                        $viewUrlPath,
                                        [
                                            $urlEntityParamName => $item['id'],
                                        ]
                                    ),
                                    'label' => __('Re-Sync'),
                                    'class' => 'action-primary',
                                ],
                            ];
                        }
                    }
                } catch (Exception $e) {
                    // Rendering must not mutate data: just flag the missing product in the cell
                    $item[$this->getData('name')] = [
                        'view' => [
                            'label' => __('Product missing'),
                            'class' => 'action-secondary',
                        ],
                    ];
                }
            }
        }
        return $dataSource;
    }
}
