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
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }
        // $item['lable'] here is already the RENDERED Status HTML (the Status column's
        // prepareDataSource runs before this one), so it can't be read as 0/1. Read the
        // RAW status from the table to tell Error (0) from Success (1).
        $ids = [];
        foreach ($dataSource['data']['items'] as $it) {
            if (isset($it['id'])) {
                $ids[] = (int) $it['id'];
            }
        }
        $rawStatus = [];
        if (!empty($ids)) {
            $connection = $this->_resource->getConnection();
            $select = $connection->select()
                ->from($this->_resource->getTableName('canto_cron_data'), ['id', 'lable'])
                ->where('id IN (?)', $ids);
            $rawStatus = $connection->fetchPairs($select);
        }
        foreach ($dataSource['data']['items'] as &$item) {
            // Re-Sync is a RETRY action — only show it on FAILED rows (raw Status = Error,
            // lable == 0). Success/other rows get nothing.
            if (!isset($item['sku'], $item['id'])
                || !isset($rawStatus[$item['id']])
                || (int) $rawStatus[$item['id']] !== 0
            ) {
                continue;
            }
            try {
                $this->_productRepository->get($item['sku']);
                $item[$this->getData('name')] = [
                    'view' => [
                        'href' => $this->urlBuilder->getUrl(
                            $this->getData('config/viewUrlPath'),
                            [$this->getData('config/urlEntityParamName') => $item['id']]
                        ),
                        'label' => __('Re-Sync'),
                        'class' => 'action-primary',
                    ],
                ];
            } catch (Exception $e) {
                // Product was deleted — flag it instead of offering a dead Re-Sync.
                $item[$this->getData('name')] = [
                    'view' => [
                        'label' => __('Product missing'),
                        'class' => 'action-secondary',
                    ],
                ];
            }
        }
        return $dataSource;
    }
}
