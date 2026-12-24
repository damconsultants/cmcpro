<?php
/**
 * DamConsultants_Cmcpro
 *
 * CMP-769 R2: turns one Canto document asset into the Mirasvit attachment request(s)
 * it should produce — one per distinct SKU in Product Number(s). This is the pure,
 * deterministic part of the PDF sync (it does no I/O), so it can be unit-tested with
 * the vendor mocks even while Mirasvit itself is uninstalled ("mock-tested only").
 * A separate adapter takes these requests and persists them through Mirasvit.
 */

namespace DamConsultants\Cmcpro\Model;

class CantoAttachmentRequest
{
    /**
     * Supported document kinds mapped to the filename type code.
     */
    private const TYPE_CODES = [
        'user_manual'       => 'um',
        'product_spec_sheet' => 'pss',
        'ppe_inspection'    => 'pi',
        'recall_memo'       => 'rm',
    ];

    /**
     * Build one attachment request per distinct SKU for a Canto document asset.
     *
     * @param array $asset assetId, kind, title, sourceFilename, productNumbers
     * @return array list of requests (empty when the asset is unsupported/incomplete)
     */
    public function build(array $asset)
    {
        $assetId = trim((string) ($asset['assetId'] ?? ''));
        $typeCode = self::TYPE_CODES[(string) ($asset['kind'] ?? '')] ?? null;
        $filename = trim((string) ($asset['sourceFilename'] ?? ''));
        $title = trim((string) ($asset['title'] ?? ''));

        if ($assetId === '' || $typeCode === null || $filename === '') {
            return [];
        }

        $requests = [];
        foreach ($this->distinctSkus($asset['productNumbers'] ?? '') as $sku) {
            $name = $this->underscore($assetId . '_' . $sku . '_' . $typeCode . '_' . $filename);
            $requests[] = [
                'sku'             => $sku,
                'filename'        => $name,
                'source_name'     => $name,
                'label'           => $title,
                'file_type'       => 'pdf',
                'customer_groups' => 'all',
                'store_id'        => 0,
                'is_active'       => true,
                'target_dir'      => 'attachment/attachment/',
            ];
        }
        return $requests;
    }

    /**
     * Split Product Number(s): semicolon-separated, trimmed, no empties, deduplicated.
     *
     * @param string $raw
     * @return array
     */
    public function distinctSkus($raw)
    {
        $skus = [];
        foreach (explode(';', (string) $raw) as $sku) {
            $sku = trim($sku);
            if ($sku !== '' && !in_array($sku, $skus, true)) {
                $skus[] = $sku;
            }
        }
        return $skus;
    }

    /**
     * Replace spaces with underscores (CMP-769 R2 filename rule).
     *
     * @param string $value
     * @return string
     */
    private function underscore($value)
    {
        return str_replace(' ', '_', trim((string) $value));
    }
}
