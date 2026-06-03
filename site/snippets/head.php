<?php
$locale = $locale ?? $site->option('site.language', 'en');
$pageTitle = isset($page) ? htmlspecialchars($page->title(), ENT_QUOTES) : (isset($collection) ? htmlspecialchars($collection->name(), ENT_QUOTES) : '');
$siteTitle = htmlspecialchars($site->option('site.title', 'gestalt'), ENT_QUOTES);
$description = isset($collection)
    ? htmlspecialchars($collection->name() . ' — ' . $site->option('site.description', ''), ENT_QUOTES)
    : htmlspecialchars($site->option('site.description', ''), ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="<?= $locale ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= $description ?>">
    <title><?= $pageTitle ? "$pageTitle — $siteTitle" : $siteTitle ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Martian+Mono:wght@300;400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= url('style.css') ?>">
</head>
<body>
