<?php

/**
 * gestalt - API Users Delete
 *
 * Deletes a user.
 */

require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

auth::requirePermission('user.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

csrf::require();

$username = trim($_POST['username'] ?? '');

if ($username === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Username is required.',
        'errors'  => ['username' => 'Username is required.'],
    ]);
    exit;
}

// Prevent deleting yourself
$currentUsername = auth::username();
if ($username === $currentUsername) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'You cannot delete your own account.']);
    exit;
}

try {
    $config = (include SITE_DIR . '/config.php');
    $users  = $config['users'] ?? [];

    $found = false;
    $newUsers = [];
    foreach ($users as $user) {
        if (($user['username'] ?? '') === $username) {
            $found = true;
            continue;
        }
        $newUsers[] = $user;
    }

    if (!$found) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'User not found.']);
        exit;
    }

    // Prevent removing the last admin
    $adminCount = 0;
    foreach ($newUsers as $u) {
        if (($u['role'] ?? 'user') === 'admin') {
            $adminCount++;
        }
    }
    if ($adminCount === 0) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Cannot delete the last admin user.',
        ]);
        exit;
    }

    $config['users'] = $newUsers;

    $phpContent = "<?php\n\nreturn " . var_export($config, true) . ";\n";

    if (file_put_contents(SITE_DIR . '/config.php', $phpContent) === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to save configuration.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'User deleted successfully.',
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
