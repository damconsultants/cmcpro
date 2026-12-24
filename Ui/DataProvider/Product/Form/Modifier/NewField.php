<?php
namespace DamConsultants\Cmcpro\Ui\DataProvider\Product\Form\Modifier;

use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\AbstractModifier;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\Framework\Stdlib\ArrayManager;

class NewField extends AbstractModifier
{
    /**
     * @var LocatorInterface
     * @since 101.0.0
     */
    protected $locator;

    /**
     * @var UrlInterface
     * @since 101.0.0
     */
    protected $urlBuilder;

    /**
     * @var ArrayManager
     * @since 101.0.0
     */
    protected $arrayManager;
    /**
     * @var $layoutFactory
     */
    protected $layoutFactory;

    /**
     * @param LocatorInterface $locator
     * @param UrlInterface $urlBuilder
     * @param LayoutFactory $layoutFactory
     * @param ArrayManager $arrayManager
     */
    public function __construct(
        LocatorInterface $locator,
        UrlInterface $urlBuilder,
        LayoutFactory $layoutFactory,
        ArrayManager $arrayManager
    ) {
        $this->locator = $locator;
        $this->urlBuilder = $urlBuilder;
        $this->layoutFactory = $layoutFactory;
        $this->arrayManager = $arrayManager;
    }
    /**
     * @inheritdoc
     * @since 101.0.0
     */
    public function modifyMeta(array $meta)
    {
       
        $meta = $this->customizeCategoriesField($meta);
        $meta = $this->getModalConfig($meta);
        $meta = $this->doccustomizeCategoriesField($meta);
        $meta = $this->getDocModalConfig($meta);

        return $meta;
    }
    /**
     * @inheritdoc
     * @since 101.0.0
     */
    public function modifyData(array $data)
    {
        return $data;
    }
    /**
     * Get Modal Config
     *
     * @param array $meta
     */
    protected function getModalConfig($meta)
    {
       
        return $this->arrayManager->set(
            'canto_url_modal',
            $meta,
            [
            'arguments' => [
                'data' => [
                    'config' => [
                        'componentType' => \Magento\Ui\Component\Modal::NAME,
                        'dataScope' => '',
                        'provider' => static::FORM_NAME . '.product_form_data_source',
                        'additionalClasses' => 'canto_gallery',
                        'ns' => static::FORM_NAME,
                        'options' => [
                            'title' => __('Cmcpro Gallery'),
                            'buttons' => [
                                [
                                    'text' => __('Save'),
                                    'class' => 'action-primary save_image',
                                    'actions' => [
                                        
                                        'closeModal',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'children' => [
                'canto_modal' => [
                    'arguments' => [
                        'data' => [
                            'config' => [
                                'autoRender' => false,
                                'componentType' => 'container',
                                'component' => 'Magento_Ui/js/form/components/html',
                                'dataScope' => 'data.product',
                                'externalProvider' => 'data.product_data_source',
                                'ns' => static::FORM_NAME,
                                'render_url' => $this->urlBuilder->getUrl('mui/index/render'),
                                'realTimeLink' => true,
                                'behaviourType' => 'edit',
                                "content" => $this->layoutFactory->create()->createBlock(
                                    \DamConsultants\Cmcpro\Block\Adminhtml\Catalog\Product\Form\Gallery::class
                                )->toHtml(),
                                'externalFilterMode' => true,
                                'currentProductId' => $this->locator->getProduct()->getId(),
                            ],
                        ],
                    ],
                ],
            ],
            ]
        );
    }
    /**
     * Customize Categories field
     *
     * @param array $meta
     * @return array
     * @throws LocalizedException
     * @since 101.0.0
     */
    protected function customizeCategoriesField(array $meta)
    {
        $fieldCode = 'canto_multi_img';
        $canto = 'canto_isMain';
        $cronSync = 'canto_cron_sync';
        $autoReplace = 'canto_auto_replace';
        $deletecron = 'canto_delete_cron';
        $path = $this->arrayManager->findPath($canto, $meta, null, 'children');
        $pathcron = $this->arrayManager->findPath($cronSync, $meta, null, 'children');
        $pathauto = $this->arrayManager->findPath($autoReplace, $meta, null, 'children');
        $pathdelete = $this->arrayManager->findPath($deletecron, $meta, null, 'children');
        if ($path) {
            $meta = $this->arrayManager->set("{$path}/arguments/data/config/visible", $meta, false);
        }
        if ($pathcron) {
            $meta = $this->arrayManager->set("{$pathcron}/arguments/data/config/visible", $meta, false);
        }
        if ($pathauto) {
            $meta = $this->arrayManager->set("{$pathauto}/arguments/data/config/visible", $meta, false);
        }
        if ($pathdelete) {
            $meta = $this->arrayManager->set("{$pathdelete}/arguments/data/config/visible", $meta, false);
        }
        $elementPath = $this->arrayManager->findPath($fieldCode, $meta, null, 'children');
        $containerPath = $this->arrayManager->findPath(static::CONTAINER_PREFIX . $fieldCode, $meta, null, 'children');
        $fieldIsDisabled = $this->locator->getProduct()->isLockedAttribute($fieldCode);

        if (!$elementPath) {
            return $meta;
        }
        $value = [
            'arguments' => [
                'data' => [
                    'config' => [
                        'label' => false,
                        'required' => false,
                        'dataScope' => '',
                        'breakLine' => false,
                        'formElement' => 'container',
                        'componentType' => 'container',
                        'component' => 'Magento_Ui/js/form/components/group',
                        'disabled' => $this->locator->getProduct()->isLockedAttribute($fieldCode),
                    ],
                ],
            ],
            'children' => [
                $fieldCode => [
                    'arguments' => [
                        'data' => [
                            'config' => [
                                'formElement' => \Magento\Ui\Component\Form\Field::NAME,
                                'componentType' => \Magento\Ui\Component\Form\Element\Textarea::NAME,
                                'dataScope' => $fieldCode,
                                'dataType' => \Magento\Ui\Component\Form\Element\DataType\Text::NAME,
                                'sortOrder' => 10,
                                'additionalClasses' => 'admin__field canto_gallery_text_url',
                                'visible' => true,
                                'disabled' => false,
                            ],
                        ],
                    ],
                ],
            ]
        ];
        $value['children']['canto_image'] = [
                'arguments' => [
                    'data' => [
                        'config' => [
                            'title' => __('Cmcpro Image'),
                            'formElement' => 'container',
                            'additionalClasses' => 'admin__field-small canto_url',
                            'componentType' => 'container',
                            'disabled' => $fieldIsDisabled,
                            'component' => 'Magento_Ui/js/form/components/button',
                            'template' => 'ui/form/components/button/container',
                            'actions' => [
                                [
                                    'targetName' => 'product_form.product_form.canto_url_modal',
                                    'actionName' => 'openModal',
                                ],
                            ],
                            'additionalForGroup' => true,
                            'displayArea' => 'insideGroup',
                            'sortOrder' => 20,
                            'dataScope'  => $fieldCode,
                        ],
                    ],
                ]
            ];
        $meta = $this->arrayManager->merge($containerPath, $meta, $value);

        return $meta;
    }
    /**
     * Get Modal Config
     *
     * @param array $meta
     */
    protected function getDocModalConfig($meta)
    {
       
        return $this->arrayManager->set(
            'canto_doc_modal',
            $meta,
            [
            'arguments' => [
                'data' => [
                    'config' => [
                        'componentType' => \Magento\Ui\Component\Modal::NAME,
                        'dataScope' => '',
                        'provider' => static::FORM_NAME . '.product_form_data_source',
                        'additionalClasses' => 'canto_doc_gallery',
                        'ns' => static::FORM_NAME,
                        'options' => [
                            'title' => __('Cmcpro Document Gallery'),
                            'buttons' => [
                                [
                                    'text' => __('Save'),
                                    'class' => 'action-primary save_doc',
                                    'actions' => [
                                        
                                        'closeModal',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'children' => [
                'canto_modal' => [
                    'arguments' => [
                        'data' => [
                            'config' => [
                                'autoRender' => false,
                                'componentType' => 'container',
                                'component' => 'Magento_Ui/js/form/components/html',
                                'dataScope' => 'data.product',
                                'externalProvider' => 'data.product_data_source',
                                'ns' => static::FORM_NAME,
                                'render_url' => $this->urlBuilder->getUrl('mui/index/render'),
                                'realTimeLink' => true,
                                'behaviourType' => 'edit',
                                "content" => $this->layoutFactory->create()->createBlock(
                                    \DamConsultants\Cmcpro\Block\Adminhtml\Catalog\Product\Form\CantoDoc::class
                                )->toHtml(),
                                'externalFilterMode' => true,
                                'currentProductId' => $this->locator->getProduct()->getId(),
                            ],
                        ],
                    ],
                ],
            ],
            ]
        );
    }
    /**
     * Customize Categories field
     *
     * @param array $meta
     * @return array
     * @throws LocalizedException
     * @since 101.0.0
     */
    protected function doccustomizeCategoriesField(array $meta)
    {
        $fieldCode = 'canto_document';
        $elementPath = $this->arrayManager->findPath($fieldCode, $meta, null, 'children');
        $containerPath = $this->arrayManager->findPath(static::CONTAINER_PREFIX . $fieldCode, $meta, null, 'children');
        $fieldIsDisabled = $this->locator->getProduct()->isLockedAttribute($fieldCode);

        if (!$elementPath) {
            return $meta;
        }

        $value = [
            'arguments' => [
                'data' => [
                    'config' => [
                        'label' => false,
                        'required' => false,
                        'dataScope' => '',
                        'breakLine' => false,
                        'formElement' => 'container',
                        'componentType' => 'container',
                        'component' => 'Magento_Ui/js/form/components/group',
                        'disabled' => $this->locator->getProduct()->isLockedAttribute($fieldCode),
                    ],
                ],
            ],
            'children' => [
                $fieldCode => [
                    'arguments' => [
                        'data' => [
                            'config' => [
                                'formElement' => \Magento\Ui\Component\Form\Field::NAME,
                                'componentType' => \Magento\Ui\Component\Form\Element\Textarea::NAME,
                                'dataScope' => $fieldCode,
                                'dataType' => \Magento\Ui\Component\Form\Element\DataType\Text::NAME,
                                'sortOrder' => 10,
                                'additionalClasses' => 'admin__field canto_gallery_doc_url',
                                'visible' => true,
                                'disabled' => false,
                            ],
                        ],
                    ],
                ],
            ]
        ];
        $value['children']['canto_image'] = [
                'arguments' => [
                    'data' => [
                        'config' => [
                            'title' => __('Cmcpro Doc'),
                            'formElement' => 'container',
                            'additionalClasses' => 'admin__field-small canto_url_doc',
                            'componentType' => 'container',
                            'disabled' => $fieldIsDisabled,
                            'component' => 'Magento_Ui/js/form/components/button',
                            'template' => 'ui/form/components/button/container',
                            'actions' => [
                                [
                                    'targetName' => 'product_form.product_form.canto_doc_modal',
                                    'actionName' => 'openModal',
                                ],
                            ],
                            'additionalForGroup' => true,
                            'displayArea' => 'insideGroup',
                            'sortOrder' => 20,
                            'dataScope'  => $fieldCode,
                        ],
                    ],
                ]
            ];
        $meta = $this->arrayManager->merge($containerPath, $meta, $value);

        return $meta;
    }
}
