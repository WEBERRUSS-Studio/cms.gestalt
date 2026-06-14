<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

Auth::require();
Csrf::validate();

if (!isset($_POST['slug'])) {
    Response::json(['success' => false, 'message' => 'Plugin slug is required.'])->send();
    exit;
}

$slug = $_POST['slug'];
$platform = new ExtensionPlatform();
$result = $platform->install($slug);

Response::json($result)->send();
