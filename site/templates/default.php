<?php use gestalt\Str; $locale = $locale ?? $site->option('site.language', 'en'); ?>
<!DOCTYPE html>
<html lang="<?= $locale ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= htmlspecialchars($site->option('site.description', ''), ENT_QUOTES) ?>">
    <title><?= htmlspecialchars($page->title(), ENT_QUOTES) ?> - <?= htmlspecialchars($site->option('site.title', 'My Website'), ENT_QUOTES) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Martian+Mono:wght@300&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= url('style.css') ?>">
</head>
<body>
    <?php echo snippet('header', [], true) ?>

    <main class="container">
        <article class="page-content">
            <h1><?= htmlspecialchars($page->title(), ENT_QUOTES) ?></h1>

            <?php if ($page->subtitle()): ?>
                <p class="subtitle"><?= htmlspecialchars($page->subtitle(), ENT_QUOTES) ?></p>
            <?php endif; ?>

            <div class="content">
                <?= Str::markdown($page->content('content')) ?>
            </div>
        </article>
    </main>

    <?php echo snippet('footer', [], true) ?>
</body>
</html>
