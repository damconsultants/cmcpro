<?php

namespace DamConsultants\Cmcpro\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class CantoDomainChangeObserver implements ObserverInterface
{
    /**
     * @var $_datahelper
     */
    protected $_datahelper;
    /**
     * @var $resourceConnection
     */
    protected $resourceConnection;
    /**
     * @var $defaultMetaPropertyFactory
     */
    protected $defaultMetaPropertyFactory;
    /**
     * @var $messageManager
     */
    protected $messageManager;
    /**
     * @var $_logger
     */
    protected $_logger;

    /**
     * CantoDomainChangeObserver
     *
     * @param \DamConsultants\Cmcpro\Helper\Data $dataHelper
     * @param \Magento\Framework\App\ResourceConnection $resourceConnection
     * @param \DamConsultants\Cmcpro\Model\DefaultMetaPropertyFactory $defaultMetaPropertyFactory
     * @param \Magento\Framework\Message\ManagerInterface $messageManager
     * @param \Psr\Log\LoggerInterface $logger
     */
    public function __construct(
        \DamConsultants\Cmcpro\Helper\Data $dataHelper,
        \Magento\Framework\App\ResourceConnection $resourceConnection,
        \DamConsultants\Cmcpro\Model\DefaultMetaPropertyFactory $defaultMetaPropertyFactory,
        \Magento\Framework\Message\ManagerInterface $messageManager,
        \Psr\Log\LoggerInterface $logger
    ) {
        $this->_datahelper = $dataHelper;
        $this->resourceConnection = $resourceConnection;
        $this->defaultMetaPropertyFactory = $defaultMetaPropertyFactory;
        $this->messageManager = $messageManager;
        $this->_logger = $logger;
    }

    /**
     * Execute
     *
     * @param \Magento\Framework\Event\Observer $observer
     * @return $this
     */
    public function execute(Observer $observer)
    {
        $changed_paths = (array) $observer->getEvent()->getData('changed_paths');
        if (!in_array(\DamConsultants\Cmcpro\Helper\Data::CANTO_DOMAIN, $changed_paths)) {
            return $this;
        }

        $connection = $this->resourceConnection->getConnection();
        $connection->truncateTable($this->resourceConnection->getTableName('canto_default_metaproperty'));
        $connection->truncateTable($this->resourceConnection->getTableName('canto_metaproperty'));

        try {
            $response = $this->_datahelper->getCantoMetaProperites();
            $metaproperties_data = json_decode($response, true);
            if (!empty($metaproperties_data['data']) && is_array($metaproperties_data['data'])
                && $metaproperties_data['status'] == 1) {
                foreach ($metaproperties_data['data'] as $meta) {
                    $model = $this->defaultMetaPropertyFactory->create();
                    $model->setData([
                        'property_name' => $meta['name'],
                        'property_id' => $meta['id'],
                        'canto_property_slug' => $meta['id'],
                        'property_search_query' => "",
                        'possible_values' => "",
                        'status' => 1
                    ])->save();
                }
                $this->messageManager->addSuccessMessage(
                    __('Cmcpro domain changed. Meta properties synced again, please set the meta property mapping again.')
                );
            }
        } catch (\Exception $e) {
            $this->_logger->error('Cmcpro meta property sync error: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('Meta property sync failed: %1', $e->getMessage()));
        }
        return $this;
    }
}
