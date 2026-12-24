<?php

namespace DamConsultants\Cmcpro\Model;

class CantoWebhookLog extends \Magento\Framework\Model\AbstractModel
{
    protected const CACHE_TAG = 'DamConsultants_Cmcpro';

    /**
     * @var $_cacheTag
     */
    protected $_cacheTag = 'DamConsultants_Cmcpro';

    /**
     * @var $_eventPrefix
     */
    protected $_eventPrefix = 'DamConsultants_Cmcpro';

    /**
     * Cmcpro Webhook Log
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(\DamConsultants\Cmcpro\Model\ResourceModel\CantoWebhookLog::class);
    }
}
