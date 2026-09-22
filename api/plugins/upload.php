<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

Auth::require();
// Plugin uploads write executable code into plugins/ — admin only (audit 2026-09-22, P1-2).
Auth::requirePermission('admin');
Csrf::validate();

if (!isset($_FILES['plugin'])) {
    Response::json(['success' => false, 'message' => 'No plugin file uploaded.'])->send();
    exit;
}

$file = $_FILES['plugin'];

// Basic validation of the uploaded file
if ($file['error'] !== UPLOAD_ERR_OK) {
    Response::json(['success' => false, 'message' => 'File upload error: ' . $file['error']])->send();
    exit;
}

if (pathinfo($file['name'], PATHINFO_EXTENSION) !== 'zip') {
    Response::json(['success' => false, 'message' => 'Only ZIP files are allowed.'])->send();
    exit;
}

$platform = new ExtensionPlatform();
$result = $platform->installFromZip($file['tmp_name']);

Response::json($result)->send();
