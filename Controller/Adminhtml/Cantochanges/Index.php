<?php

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

namespace DamConsultants\Cmcpro\Controller\Adminhtml\Cantochanges;

use DamConsultants\Cmcpro\Helper\Data;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MetaPropertyCollectionFactory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;

class Index extends Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::import';

    /**
     * @var $cantoDomain
     */
    public $cantoDomain = "";

    /**
     * @var $by_redirecturl
     */
    public $by_redirecturl;
    /**
     * @var $b_datahelper
     */
    protected $b_datahelper;
    /**
     * @var $metaPropertyCollectionFactory
     */
    protected $metaPropertyCollectionFactory;
    /**
     * @var JsonFactory
     */
    protected $resultJsonFactory;

    /**
     * Index
     * @param Context $context
     * @param MetaPropertyCollectionFactory $metaPropertyCollectionFactory
     * @param Data $cantoData
     * @param JsonFactory $resultJsonFactory
     */
    public function __construct(
        Context $context,
        MetaPropertyCollectionFactory $metaPropertyCollectionFactory,
        Data $cantoData,
        JsonFactory $resultJsonFactory
    ) {
        $this->b_datahelper = $cantoData;
        $this->metaPropertyCollectionFactory = $metaPropertyCollectionFactory;
        $this->resultJsonFactory = $resultJsonFactory;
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
        $res_array = [
            "status" => 0,
            "data" => 0,
            "message" => "something went wrong please try again. |
            please logout and login again"
        ];
        if ($this->getRequest()->isAjax()) {
            $new_value_obj = $this->getRequest()->getPost("new_valu_array");
            $bdomain = $this->getRequest()->getPost("bdomain");
            $bdomain = (string) $bdomain;
            $canto_auth = $this->loadcredential();
            if ($canto_auth == 1) {
                $bdomain_chk_cookies = str_replace("https://", "", $bdomain);
                $bdomain_chk_config = str_replace(
                    "https://",
                    "",
                    $this->b_datahelper->getCantoDom()
                );
                $collection_data_value = [];
                $collection_data_slug_val = [];
                $collection = $this->metaPropertyCollectionFactory->create()->getData();
                if (count($collection) >= 1) {
                    foreach ($collection as $key => $collection_value) {
                        $collection_data_value[] = [
                            'id' => $collection_value['id'],
                            'property_name' => $collection_value['property_name'],
                            'property_id' => $collection_value['property_id'],
                            'magento_attribute' => $collection_value['magento_attribute'],
                            'attribute_id' => $collection_value['attribute_id'],
                            'canto_property_slug' => $collection_value['canto_property_slug'],
                            'system_slug' => $collection_value['system_slug'],
                            'system_name' => $collection_value['system_name']
                        ];
                        $collection_data_slug_val[$collection_value['system_slug']] = [
                            'canto_property_slug' => $collection_value['canto_property_slug'],
                            'property_id' => $collection_value['property_id']
                        ];
                    }
                }
                if ($bdomain_chk_cookies == $bdomain_chk_config) {
                    $canto_auth = [
                        "cantoDomain" => $bdomain_chk_config,
                        "redirectUri" => $this->b_datahelper->getRedirecturl(),
                        "new_value_obj" => $new_value_obj,
                        "collection_data_value" => $collection_data_slug_val
                    ];
                    $api_response = $this->b_datahelper->changeCantoAssetsDetails($canto_auth);
                    $api_response = json_decode($api_response, true);
                    if (isset($api_response["status"]) && $api_response["status"] == 1) {
                        $res_array["status"] = $api_response["status"];
                        $res_array["data"] = $api_response["data"];
                        $res_array["message"] = $api_response["message"];
                    } else {
                        $res_array["data"] = $api_response;
                        $res_array["message"] = $api_response["message"] ?? "Unknown API error";
                    }
                } else {
                    $res_array["message"]="Please Check Your Entered Cmcpro Domain | Please Check Your Credentials";
                }
            } else {
                $res_array["message"] = $canto_auth;
            }
        }
        return $result->setData($res_array);
    }
    /**
     * Useing Helper
     *
     * @return getLoadCredential
     */
    public function loadcredential()
    {
        return $this->b_datahelper->getLoadCredential();
    }
}
