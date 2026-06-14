<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

Auth::require();

$query = $_GET['q'] ?? '';
$page = (int) ($_GET['page'] ?? 1);
$perPage = (int) ($_GET['per_page'] ?? 20);

$platform = new ExtensionPlatform();
$result = $platform->search($query, $page, $perPage);

Response::json($result)->send();
