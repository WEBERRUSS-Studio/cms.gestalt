<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - ETag Utility
 *
 * Provides weak ETag generation and validation for HTTP conditional requests.
 * Follows RFC 7232: weak ETags use the W/ prefix and are based on content hash.
 */
class Etag
{
    /**
     * Generate a weak ETag string from arbitrary data.
     *
     * @param mixed $data The data to hash (will be serialized).
     * @return string A weak ETag string (without W/ prefix).
     */
    public static function generate(mixed $data): string
    {
        $serialized = match (true) {
            is_string($data) => $data,
            is_array($data) => self::serializeArray($data),
            default => serialize($data),
        };

        $hash = hash('xxh128', $serialized);
        return sprintf('w/"%s-%s"', strtolower(substr($hash, 0, 16)), strlen($serialized));
    }

    /**
     * Recursively serialize an array to a deterministic string for ETag generation.
     *
     * @param array $data The array to serialize.
     * @return string A deterministic string representation.
     */
    private static function serializeArray(array $data): string
    {
        // Sort keys for deterministic ordering
        ksort($data, SORT_STRING);

        $parts = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $parts[] = $key . '=' . self::serializeArray($value);
            } else {
                $parts[] = $key . '=' . (string)$value;
            }
        }

        return implode(',', $parts);
    }

    /**
     * Validate a client ETag against a server ETag.
     *
     * Supports:
     * - Exact match: "etag123" === "etag123"
     * - Wildcard: "*" matches any server ETag
     * - Multiple ETags: "etag1", "etag2" — returns true if any match
     *
     * @param string|null $clientEtag The If-None-Match header value from the client.
     * @param string $serverEtag The server-generated ETag.
     * @return bool True if the ETags match (client has the current version).
     */
    public static function validate(?string $clientEtag, string $serverEtag): bool
    {
        if ($clientEtag === null || $clientEtag === '') {
            return false;
        }

        // Wildcard matches everything
        if (trim($clientEtag) === '*') {
            return true;
        }

        // Extract the ETag value from server ETag (remove W/ prefix and quotes)
        $serverValue = trim($serverEtag);
        // Remove surrounding quotes if present
        $serverValue = trim($serverValue, '"');
        // Remove W/ or w/ prefix if present
        $serverValue = preg_replace('/^[wW]\//', '', $serverValue);
        $serverValue = trim($serverValue, '"');

        // Split by comma for multiple ETags
        $clientEtags = array_map('trim', explode(',', $clientEtag));

        foreach ($clientEtags as $clientEtagItem) {
            // Remove surrounding quotes if present
            $clientValue = trim($clientEtagItem, '"');
            // Remove W/ or w/ prefix if present
            $clientValue = preg_replace('/^[wW]\//', '', $clientValue);
            // Remove surrounding quotes again if present
            $clientValue = trim($clientValue, '"');

            if ($clientValue === $serverValue) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the If-None-Match header from the current request.
     *
     * @return string|null The header value, or null if not present.
     */
    public static function getClientEtag(): ?string
    {
        return $_SERVER['HTTP_IF_NONE_MATCH'] ?? null;
    }

    /**
     * Check if the client's cached version is still valid.
     * Returns true if a 304 Not Modified should be sent.
     *
     * @param mixed $data The data to generate an ETag from.
     * @return bool True if the client's cache is still valid.
     */
    public static function isFresh(mixed $data): bool
    {
        $serverEtag = self::generate($data);
        $clientEtag = self::getClientEtag();

        return self::validate($clientEtag, $serverEtag);
    }
}
