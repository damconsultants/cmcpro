<?php
/**
 * DamConsultants_Cmcpro
 *
 * CMP-769 R3: "remove only after a complete inventory". A sync may only delete or
 * wipe a product's Canto media when the asset list it is comparing against is known
 * to be complete and trustworthy. A failed, truncated or glitchy API response must
 * never be read as "the asset is gone" — otherwise good images get deleted.
 *
 * Pure decision function (no I/O), so it is unit-testable without the network.
 */

namespace DamConsultants\Cmcpro\Model;

class InventoryGuard
{
    /**
     * Whether an asset-detail API response is complete enough to base removals on.
     *
     * Conservative by design: it returns true only on positive evidence of a good,
     * whole response. Anything unexpected returns false, so the caller keeps the
     * existing media instead of risking a false delete.
     *
     * @param array $response decoded get-assets-detail response
     * @return bool
     */
    public function isComplete(array $response)
    {
        if (($response['status'] ?? null) != 1) {
            return false;
        }
        $data = $response['data'] ?? null;
        if (!is_array($data)) {
            return false;
        }
        // When the source reports a total match count, every match must be present:
        // a shorter results list means the response was truncated (partial page).
        if (isset($data['found']) && is_numeric($data['found'])) {
            $results = is_array($data['results'] ?? null) ? $data['results'] : [];
            if (count($results) < (int) $data['found']) {
                return false;
            }
        }
        return true;
    }
}
