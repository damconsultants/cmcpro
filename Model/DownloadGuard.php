<?php
/**
 * DamConsultants_Cmcpro
 *
 * CMP-769 R3 security helpers for the sync/download paths: only fetch HTTPS Canto
 * URLs, keep file type/size/name within limits, and strip credentials and signed-URL
 * parameters out of anything written to a run report. Pure functions, so they are
 * unit-testable without the network or Magento.
 */

namespace DamConsultants\Cmcpro\Model;

class DownloadGuard
{
    /**
     * Canto hosts we are allowed to download from.
     */
    private const ALLOWED_HOSTS = [
        'canto.com', 'canto.global', 'canto.de', 'flightbycanto.com', 'cantoflight.com', 'cantodemo.com'
    ];

    /**
     * Query-string keys whose values must never reach a log/report.
     */
    private const SECRET_KEYS = [
        'signature', 'key-pair-id', 'expires', 'policy', 'token', 'access_token',
        'x-amz-signature', 'x-amz-credential', 'x-amz-security-token', 'awsaccesskeyid'
    ];

    /**
     * Only HTTPS URLs pointing at a Canto host may be downloaded.
     *
     * @param string $url
     * @return bool
     */
    public function isAllowedUrl($url)
    {
        // phpcs:disable Magento2.Functions.DiscouragedFunction
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            return false;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        // phpcs:enable Magento2.Functions.DiscouragedFunction
        if ($host === '') {
            return false;
        }
        foreach (self::ALLOWED_HOSTS as $suffix) {
            if ($host === $suffix || substr($host, -(strlen($suffix) + 1)) === '.' . $suffix) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the filename extension is in the allowed list (case-insensitive).
     *
     * @param string $filename
     * @param array $allowedExtensions e.g. ['pdf'] or ['jpg','png','gif','webp']
     * @return bool
     */
    public function isAllowedFile($filename, array $allowedExtensions)
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $ext = strtolower((string) pathinfo((string) $filename, PATHINFO_EXTENSION));
        return $ext !== '' && in_array($ext, array_map('strtolower', $allowedExtensions), true);
    }

    /**
     * Whether a byte size is over the limit (0/negative limit means "no limit").
     *
     * @param int $bytes
     * @param int $maxBytes
     * @return bool
     */
    public function exceedsMaxSize($bytes, $maxBytes)
    {
        return $maxBytes > 0 && (int) $bytes > (int) $maxBytes;
    }

    /**
     * Reduce a filename to safe components (no path traversal, no odd characters).
     *
     * @param string $name
     * @return string
     */
    public function safeFilename($name)
    {
        $name = str_replace(['\\', '/'], '_', (string) $name);
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
        return ltrim($name, '.');
    }

    /**
     * Remove credentials and signed-URL parameters from a string before it is logged.
     * Keeps the host/path so reports stay useful, hides the secret bits.
     *
     * @param string $text
     * @return string
     */
    public function redact($text)
    {
        $text = (string) $text;
        // Bearer / Basic authorization headers
        $text = preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]+/i', '$1 [REDACTED]', $text);
        // signed-URL query parameters (value up to the next & or whitespace or quote)
        $keys = implode('|', array_map('preg_quote', self::SECRET_KEYS));
        $text = preg_replace('/([?&](?:' . $keys . ')=)[^&\s"\']+/i', '$1[REDACTED]', $text);
        return $text;
    }
}
