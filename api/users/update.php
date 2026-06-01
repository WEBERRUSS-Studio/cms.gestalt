<?php

/**
 * gestalt - API Users Update
 *
 * Updates an existing user.
 */

require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

auth::requirePermission('user.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

csrf::require();

$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');
$role     = in_array(trim($_POST['role'] ?? 'user'), ['admin', 'redakteur', 'editor', 'user'], true)
    ? trim($_POST['role'] ?? 'user')
    : null;
$email    = trim($_POST['email'] ?? '');
$enabled  = isset($_POST['enabled']) ? (bool)$_POST['enabled'] : null;

if ($username === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Username is required.',
        'errors'  => ['username' => 'Username is required.'],
    ]);
    exit;
}

try {
    $config = (include SITE_DIR . '/config.php');
    $users  = $config['users'] ?? [];

    $found = false;
    foreach ($users as &$user) {
        if (($user['username'] ?? '') === $username) {
            $found = true;

            if ($role !== null) {
                $user['role'] = $role;
            }
            if ($email !== '') {
                $user['email'] = $email;
            }
            if ($enabled !== null) {
                $user['enabled'] = $enabled;
            }
            if ($password !== '' && strlen($password) >= 4) {
                $user['password'] = auth::hash($password);
            }
            break;
        }
    }
    unset($user);

    if (!$found) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'User not found.']);
        exit;
    }

    $config['users'] = $users;

    $phpContent = "<?php\n\nreturn " . var_export($config, true) . ";\n";

    if (file_put_contents(SITE_DIR . '/config.php', $phpContent) === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to save configuration.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'User updated successfully.',
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
