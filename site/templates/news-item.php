<?php use gestalt\Str; $locale = $locale ?? $site->option('site.language', 'en'); ?>
<!DOCTYPE html>
<html lang="<?= $locale ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= htmlspecialchars($entry->get('excerpt', '') ?: $site->option('site.description', ''), ENT_QUOTES) ?>">
    <title><?= htmlspecialchars($entry->get('title', ''), ENT_QUOTES) ?> - <?= htmlspecialchars($site->option('site.title', 'My Website'), ENT_QUOTES) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Martian+Mono:wght@300&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= url('style.css') ?>">
</head>
<body class="entry">
    <?php echo snippet('header', [], true) ?>

    <main class="container">
        <nav class="breadcrumb">
            <a href="<?= $collection->url() ?>"><?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></a>
            <span class="breadcrumb-separator">&rsaquo;</span>
            <span class="breadcrumb-current"><?= htmlspecialchars($entry->get('title', ''), ENT_QUOTES) ?></span>
        </nav>

        <article class="entry-single">
            <header class="entry-header">
                <h1><?= htmlspecialchars($entry->get('title', ''), ENT_QUOTES) ?></h1>

                <div class="entry-meta">
                    <?php $entryDate = $entry->get('date', ''); if ($entryDate): ?>
                        <time class="entry-date" datetime="<?= htmlspecialchars($entryDate, ENT_QUOTES) ?>">
                            <?= formatDate($entryDate) ?>
                        </time>
                    <?php endif; ?>
                </div>
            </header>

            <?php $excerpt = $entry->get('excerpt', ''); if ($excerpt): ?>
                <p class="entry-excerpt"><?= htmlspecialchars($excerpt, ENT_QUOTES) ?></p>
            <?php endif; ?>

            <div class="entry-content">
                <?= Str::markdown($entry->get('content', '')) ?>
            </div>
        </article>

        <div class="entry-navigation">
            <a href="<?= $collection->url() ?>" class="back-link">&larr; <?= __('back-to-collection', ['name' => $collection->name()]) ?></a>
        </div>
    </main>

    <?php echo snippet('footer', [], true) ?>
</body>
</html>
