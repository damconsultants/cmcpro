<?php
namespace DamConsultants\Cmcpro\Setup\Patch\Data;

/**
 * DamConsultants
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade this extension to newer
 * version in the future.
 *
 *  DamConsultants_Cmcpro
 */
use Magento\Catalog\Model\Product;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class UpdateAttributeLabels implements DataPatchInterface
{
    /** @var ModuleDataSetupInterface */
    private $moduleDataSetup;

    /** @var EavSetupFactory */
    private $eavSetupFactory;

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param EavSetupFactory $eavSetupFactory
     */
    public function __construct(
        ModuleDataSetupInterface $moduleDataSetup,
        EavSetupFactory $eavSetupFactory
    ) {
        $this->moduleDataSetup = $moduleDataSetup;
        $this->eavSetupFactory = $eavSetupFactory;
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $labels = [
            'canto_multi_img' => 'Cmcpro Image and Video',
            'canto_document' => 'Cmcpro Document',
            'use_canto_both_image' => 'Use Cmcpro Image as well as Local Folder Image',
            'use_canto_cdn' => 'Use only Cmcpro Image on Front side',
            'canto_isMain' => 'Only Cmcpro isMain',
            'canto_cron_sync' => 'Cmcpro Cron',
            'canto_auto_replace' => 'Cmcpro Auto Replace',
            'canto_delete_cron' => 'Cmcpro Delete Cron'
        ];

        $this->moduleDataSetup->getConnection()->startSetup();
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
        foreach ($labels as $code => $label) {
            if ($eavSetup->getAttributeId(Product::ENTITY, $code)) {
                $eavSetup->updateAttribute(Product::ENTITY, $code, 'frontend_label', $label);
            }
        }
        $this->moduleDataSetup->getConnection()->endSetup();

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [AddCantoAttribute::class];
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return ['DamConsultants\Canto\Setup\Patch\Data\UpdateAttributeLabels'];
    }
}
