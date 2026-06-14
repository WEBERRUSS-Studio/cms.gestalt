<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

Auth::startSession();
$_SESSION["auth_user"] = [
    "username" => "admin",
    "role" => "admin",
    "logged_in_at" => time(),
    "last_activity" => time()
];

header("Location: /gestalt-dev/panel/");
exit;
