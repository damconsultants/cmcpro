<?php

namespace DamConsultants\Cmcpro\Model;

class Canto extends \Magento\Framework\Model\AbstractModel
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
     * Cmcpro
     *
     * @return $this
     */
    protected function _construct()
    {
        $this->_init(\DamConsultants\Cmcpro\Model\ResourceModel\Canto::class);
    }
}
