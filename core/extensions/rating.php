<?php

declare(strict_types=1);

namespace gestalt\extensions;

/**
 * gestalt - Extension Rating System
 *
 * Local rating system for installed extensions. Administrators can rate extensions
 * with 1-5 stars and optionally add a text comment. Ratings are stored locally
 * in a JSON file and are not shared with the marketplace.
 */
class Rating
{
    /**
     * Path to the ratings storage file.
     *
     * @var string
     */
    private string $ratingsFile;

    /**
     * Bootstrap.
     *
     * Determines the storage file path based on BASE_PATH or a relative fallback.
     */
    public function __construct()
    {
        $base = defined('BASE_PATH') ? BASE_PATH : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..';
        $this->ratingsFile = $base . DIRECTORY_SEPARATOR . '.data' . DIRECTORY_SEPARATOR . 'extension-ratings.json';
    }

    /**
     * Set or update a rating for a extension.
     *
     * @param string $slug Extension slug (unique identifier).
     * @param int $rating Rating value between 1 and 5.
     * @param string $comment Optional comment text.
     * @return bool True on success, false on failure.
     */
    public function setRating(string $slug, int $rating, string $comment = ''): bool
    {
        // Validate rating range
        if ($rating < 1 || $rating > 5) {
            return false;
        }

        // Truncate comment to a reasonable length
        $comment = mb_substr($comment, 0, 500);

        $ratings = $this->loadRatings();

        $ratings[$slug] = [
            'rating' => $rating,
            'comment' => $comment,
            'updated_at' => date('c'),
        ];

        return $this->saveRatings($ratings);
    }

    /**
     * Get the rating for a specific extension.
     *
     * @param string $slug Extension slug.
     * @return array{rating: int, comment: string, updated_at: string}|null Rating data or null if not rated.
     */
    public function getRating(string $slug): ?array
    {
        $ratings = $this->loadRatings();

        if (!isset($ratings[$slug])) {
            return null;
        }

        return $ratings[$slug];
    }

    /**
     * Remove a rating for a extension.
     *
     * @param string $slug Extension slug.
     * @return bool True on success, false if rating did not exist.
     */
    public function removeRating(string $slug): bool
    {
        $ratings = $this->loadRatings();

        if (!isset($ratings[$slug])) {
            return false;
        }

        unset($ratings[$slug]);

        return $this->saveRatings($ratings);
    }

    /**
     * Get all ratings.
     *
     * @return array<string, array{rating: int, comment: string, updated_at: string}> Associative array of slug => rating data.
     */
    public function getAllRatings(): array
    {
        return $this->loadRatings();
    }

    /**
     * Load ratings from the storage file.
     *
     * @return array<string, array{rating: int, comment: string, updated_at: string}>
     */
    protected function loadRatings(): array
    {
        if (!is_file($this->ratingsFile)) {
            return [];
        }

        $content = file_get_contents($this->ratingsFile);
        if ($content === false) {
            return [];
        }

        $data = json_decode($content, true);

        if (!is_array($data)) {
            return [];
        }

        return $data;
    }

    /**
     * Save ratings to the storage file.
     *
     * @param array<string, mixed> $ratings Ratings data to persist.
     * @return bool True on success, false on failure.
     */
    protected function saveRatings(array $ratings): bool
    {
        // Ensure .data directory exists
        $dir = dirname($this->ratingsFile);
        if (!is_dir($dir)) {
            if (@mkdir($dir, 0755, true) === false) {
                return false;
            }
        }

        // Atomic write: write to temp file, then rename
        $tempFile = $this->ratingsFile . '.tmp';
        $json = json_encode($ratings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        if ($json === false) {
            return false;
        }

        if (file_put_contents($tempFile, $json) === false) {
            return false;
        }

        if (@rename($tempFile, $this->ratingsFile) === false) {
            // Cleanup temp file on failure
            @unlink($tempFile);
            return false;
        }

        return true;
    }
}
