<?php

declare(strict_types=1);

/**
 * gestalt - API Extension Rating
 *
 * Manage local ratings for installed extensions.
 * GET  /api/extensions/rating?slug=extension-slug — Return rating for a extension
 * POST /api/extensions/rating — Set or update a rating
 * DELETE /api/extensions/rating?slug=extension-slug — Remove a rating
 */

// Rate limiting constants
define('EXTENSION_RATING_MAX_ATTEMPTS', 20);
define('EXTENSION_RATING_WINDOW', 900); // 15 minutes in seconds

use gestalt\extensions\Rating;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'extension_rating_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_RATING_MAX_ATTEMPTS, EXTENSION_RATING_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before rating extensions again.',
    ]);
    exit;
}

$request = Request::create();
$method = $request->method();
$rater = new Rating();

try {
    // --- GET: Return rating for a extension ---
    if ($method === 'GET') {
        $slug = $request->get('slug', '');

        if (!is_string($slug) || trim($slug) === '') {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Extension slug is required.',
            ]);
            exit;
        }

        $slug = trim($slug);

        // Validate slug format
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid extension slug.',
            ]);
            exit;
        }

        $rating = $rater->getRating($slug);

        if ($rating === null) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'No rating found for this extension.',
            ]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'data' => $rating,
        ]);
        exit;
    }

    // --- POST: Set or update a rating ---
    if ($method === 'POST') {
        Csrf::require();

        $slug = $request->post('slug', '');
        $ratingValue = $request->post('rating', null);
        $comment = $request->post('comment', '');

        // Validate slug
        if (!is_string($slug) || trim($slug) === '') {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Extension slug is required.',
            ]);
            exit;
        }

        $slug = trim($slug);

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid extension slug.',
            ]);
            exit;
        }

        // Validate rating value (must be integer 1-5)
        if ($ratingValue === null || !is_numeric($ratingValue)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Rating must be a number between 1 and 5.',
            ]);
            exit;
        }

        $ratingInt = (int) $ratingValue;

        if ($ratingInt < 1 || $ratingInt > 5) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Rating must be between 1 and 5.',
            ]);
            exit;
        }

        // Sanitize comment
        $comment = is_string($comment) ? trim($comment) : '';

        if ($rater->setRating($slug, $ratingInt, $comment)) {
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'Rating saved successfully.',
                'data' => $rater->getRating($slug),
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Failed to save rating.',
            ]);
        }
        exit;
    }

    // --- DELETE: Remove a rating ---
    if ($method === 'DELETE') {
        Csrf::require();

        $slug = $request->get('slug', '');

        if (!is_string($slug) || trim($slug) === '') {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Extension slug is required.',
            ]);
            exit;
        }

        $slug = trim($slug);

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid extension slug.',
            ]);
            exit;
        }

        if ($rater->removeRating($slug)) {
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'Rating removed successfully.',
            ]);
        } else {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'No rating found for this extension.',
            ]);
        }
        exit;
    }

    // Method not allowed
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use GET, POST, or DELETE.',
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
