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

namespace DamConsultants\Cmcpro\Controller\Adminhtml\Index;

use DamConsultants\Cmcpro\Helper\Data;
use DamConsultants\Cmcpro\Model\ResourceModel\Collection\MetaPropertyCollectionFactory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;

class Cantosave extends Action
{
    /**
     * Authorization resource
     */
    public const ADMIN_RESOURCE = 'DamConsultants_Cmcpro::config';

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
     * Cantosave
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
            "message" => "Invalid request."
        ];
        $databaseId = $this->getRequest()->getPost("databaseId");
        $datasetType = $this->getRequest()->getPost("datasetType");
        $bdomain = $this->getRequest()->getPost("bdomain");
        if ($this->getRequest()->isAjax()) {
            if (is_array($databaseId) && count($databaseId) > 0
                && is_array($datasetType) && count($datasetType) > 0
                && isset($bdomain) && !empty($bdomain)
            ) {
                $og_media_ids = $databaseId;
                $dataset_types = $datasetType;
                $bdomain = (string) $bdomain;
                $canto_auth = $this->loadcredential();
                if ($canto_auth == 1) {
                    $res_array = $this->fetchDerivatives($bdomain, $og_media_ids, $dataset_types);
                } else {
                    $res_array["message"] = $canto_auth;
                }
            } else {
                $res_array[
                    "message"
                    ]="Please check your credentials | session has expired. please logout and login again";
            }
        }

        return $result->setData($res_array);
    }

    /**
     * Check the Cmcpro domain and request the derivatives for the selected assets
     *
     * @param string $bdomain
     * @param mixed $og_media_ids
     * @param mixed $dataset_types
     * @return array
     */
    private function fetchDerivatives($bdomain, $og_media_ids, $dataset_types)
    {
        $res_array = ["status" => 0];
        $bdomain_chk_cookies = str_replace("https://", "", $bdomain);
        $bdomain_chk_config = str_replace(
            "https://",
            "",
            $this->b_datahelper->getCantoDom()
        );
        $collection_data_value = $this->getCollectionDataValue();
        if ($bdomain_chk_cookies != $bdomain_chk_config) {
            $res_array["message"]="Please Check Your Entered Cmcpro Domain | Please Check Your Credentials";
            return $res_array;
        }

        $canto_auth = [
            "cantoDomain" => $bdomain_chk_config,
            "redirectUri" => $this->b_datahelper->getRedirecturl(),
            "og_media_ids" => $og_media_ids,
            "dataset_types" => $dataset_types,
            "collection_data_value" => $collection_data_value
        ];
        $api_response = $this->b_datahelper->getDerivativesImage($canto_auth);
        $api_response = json_decode($api_response, true);

        if (!is_array($api_response)) {
            $res_array["message"] = "Invalid API response received";
            $res_array["data"] = $api_response;
            return $res_array;
        }

        if (isset($api_response["status"]) && $api_response["status"] == 1) {
            $res_array["status"] = $api_response["status"];
            $res_array["data"] = $api_response["data"] ?? [];
            $res_array["message"] = $api_response["message"] ?? "Success";
        } else {
            $res_array["data"] = $api_response;
            $res_array["message"] = $api_response["message"] ?? "Unknown API error";
        }
        return $res_array;
    }

    /**
     * Build the configured metaproperty list sent to the Cmcpro API
     *
     * @return array
     */
    private function getCollectionDataValue()
    {
        $collection_data_value = [];
        $collection = $this->metaPropertyCollectionFactory->create()->getData();
        if (is_array($collection) && count($collection) >= 1) {
            foreach ($collection as $collection_value) {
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
            }
        }
        return $collection_data_value;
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
