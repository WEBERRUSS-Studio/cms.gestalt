<?php use gestalt\Str; $locale = $locale ?? $site->option('site.language', 'en'); ?>
<!DOCTYPE html>
<html lang="<?= $locale ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= htmlspecialchars($entry->excerpt() ?: $site->option('site.description', ''), ENT_QUOTES) ?>">
    <title><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?> - <?= htmlspecialchars($site->option('site.title', 'My Website'), ENT_QUOTES) ?></title>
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
            <span class="breadcrumb-current"><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></span>
        </nav>

        <article class="entry-single">
            <header class="entry-header">
                <h1><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></h1>

                <div class="entry-meta">
                    <?php if ($entry->get('date', '')): ?>
                        <time class="entry-date" datetime="<?= htmlspecialchars($entry->get('date'), ENT_QUOTES) ?>">
                            <?= formatDate($entry->get('date')) ?>
                        </time>
                    <?php endif; ?>

                    <?php if ($entry->tags()): ?>
                        <div class="entry-tags">
                            <?php foreach ($entry->tags() as $tag): ?>
                                <span class="tag"><?= htmlspecialchars($tag, ENT_QUOTES) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($entry->get('image', '')): ?>
                    <div class="entry-featured-image">
                        <img src="<?= url($entry->get('image')) ?>" alt="<?= htmlspecialchars($entry->title(), ENT_QUOTES) ?>">
                    </div>
                <?php endif; ?>
            </header>

            <?php if ($entry->excerpt()): ?>
                <p class="entry-excerpt"><?= htmlspecialchars($entry->excerpt(), ENT_QUOTES) ?></p>
            <?php endif; ?>

            <div class="entry-content">
                <?= Str::markdown($entry->get('content')) ?>
            </div>
        </article>

        <div class="entry-navigation">
            <a href="<?= $collection->url() ?>" class="back-link">&larr; <?= __('back-to-collection', ['name' => $collection->name()]) ?></a>
        </div>
    </main>

    <?php echo snippet('footer', [], true) ?>
</body>
</html>
