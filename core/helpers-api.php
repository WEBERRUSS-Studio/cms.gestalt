<?php

declare(strict_types=1);

/**
 * gestalt - API transport and input-validation helpers
 *
 * GODFILE-09 split: the API transport domain out of the helpers grab bag — the
 * Decision-0052 one response path (jsonApiResponse/jsonApiSuccess/
 * jsonApiError, the E34 fieldErrors shape) plus the input-validation helpers
 * the endpoints answer with (normalizeFieldErrors, validateEntryId,
 * validateFilename). Function hosts like helpers.php itself: no classes, no
 * imports; helpers.php require_once's this file, callers never notice.
 * Signatures unchanged.
 */

// ========================
// JSON API Response Helpers
// ========================

if (!function_exists('jsonApiResponse')) {
    /**
     * Send a JSON API response with proper headers.
     *
     * @param mixed $data The data to encode as JSON.
     * @param int $statusCode HTTP status code.
     * @return never
     */
    function jsonApiResponse(mixed $data, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, proxy-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }
}

if (!function_exists('jsonApiSuccess')) {
    /**
     * Send a successful JSON API response.
     *
     * @param mixed $data Optional response data.
     * @param int $statusCode HTTP status code (default: 200).
     * @return never
     */
    function jsonApiSuccess(mixed $data = null, int $statusCode = 200): never
    {
        jsonApiResponse([
            'success' => true,
            'data' => $data,
        ], $statusCode);
    }
}

if (!function_exists('jsonApiError')) {
    /**
     * Send an error JSON API response.
     *
     * @param string $message Error message.
     * @param int $statusCode HTTP status code (default: 400).
     * @param array $errors Additional error details.
     * @return never
     */
    function jsonApiError(string $message, int $statusCode = 400, array $errors = [], array $fieldErrors = []): never
    {
        $payload = [
            'success' => false,
            'message' => $message,
            'errors' => $errors,
        ];
        // E34: a field-keyed map, present only when one exists - payloads stay
        // byte-identical for every caller that does not pass it.
        if ($fieldErrors !== []) {
            $payload['fieldErrors'] = $fieldErrors;
        }
        jsonApiResponse($payload, $statusCode);
    }
}

// ========================
// Input Validation Helpers
// ========================

if (!function_exists('normalizeFieldErrors')) {
    /**
     * Normalize a field-keyed error map to { field: [message, …] }.
     *
     * E34: one shape for every endpoint. Some producers store one message per field,
     * others a list; a client should never have to guess which one arrived.
     *
     * @param array<string, string|list<string>> $keyed
     * @return array<string, list<string>>
     */
    function normalizeFieldErrors(array $keyed): array
    {
        $out = [];
        foreach ($keyed as $field => $messages) {
            $out[$field] = is_array($messages)
                ? array_map('strval', $messages)
                : [(string) $messages];
        }
        return $out;
    }
}

if (!function_exists('validateEntryId')) {
    /**
     * Validate an entry ID slug.
     *
     * Entry IDs can be:
     * - Simple slugs: "about", "contact-us"
     * - Dated slugs: "2024-01-15.my-entry", "2024-01-15_my-entry"
     * - Slugs with locale suffix: "my-entry.en", "2024-01-15.my-entry.de"
     *
     * Blocks path traversal and invalid formats.
     *
     * @param string $entryId The entry ID to validate.
     * @return string|null Validated entry ID, or null if invalid.
     */
    function validateEntryId(string $entryId): ?string
    {
        // Empty ID
        if (empty($entryId)) {
            return null;
        }

        // Path traversal check
        if (str_contains($entryId, '..') || str_contains($entryId, '/') || str_contains($entryId, '\\')) {
            return null;
        }

        // Allow dated entries: YYYY-MM-DD.something or YYYY-MM-DD_something
        // Or simple slugs: lowercase alphanumeric with hyphens
        // Or slugs with locale suffix: something.en, something.de
        if (!preg_match('/^\d{4}-\d{2}-\d{2}[-._][a-z0-9][a-z0-9._-]*$/', $entryId) &&
            !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $entryId) &&
            !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*\.[a-z]{2,4}$/', $entryId)) {
            return null;
        }

        // Length check
        if (strlen($entryId) > 200) {
            return null;
        }

        return $entryId;
    }
}

if (!function_exists('validateFilename')) {
    /**
     * Validate a filename.
     *
     * Filenames must be alphanumeric with dots, hyphens, and underscores.
     * Blocks path traversal and invalid formats.
     *
     * @param string $filename The filename to validate.
     * @return string|null Validated filename, or null if invalid.
     */
    function validateFilename(string $filename): ?string
    {
        if (empty($filename)) {
            return null;
        }

        // Path traversal check
        if (str_contains($filename, '..') || str_contains($filename, '/') || str_contains($filename, '\\')) {
            return null;
        }

        // Only allow alphanumeric, dots, hyphens, underscores
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $filename)) {
            return null;
        }

        return $filename;
    }
}
