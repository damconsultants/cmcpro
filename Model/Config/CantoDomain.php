<?php
/**
 * DamConsultants Software.
 *
 * @category  DamConsultants
 * @package   DamConsultants
 * @author    DamConsultants
 */

namespace DamConsultants\Cmcpro\Model\Config;

class CantoDomain extends \Magento\Framework\App\Config\Value
{
    /**
     * After Save
     *
     * @return $this
     */
    public function afterSave()
    {
        if ($this->isValueChanged()) {
            $connection = $this->getResource()->getConnection();
            $connection->delete($this->getResource()->getTable('canto_metaproperty'));
            $connection->delete($this->getResource()->getTable('canto_default_metaproperty'));
        }
        return parent::afterSave();
    }
}
