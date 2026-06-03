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
                    <?php if ($entry->get('category', '')): ?>
                        <span class="entry-category tag"><?= htmlspecialchars($entry->get('category'), ENT_QUOTES) ?></span>
                    <?php endif; ?>

                    <?php if ($entry->get('price', '')): ?>
                        <div class="entry-price">
                            <strong>Starting at </strong><?= htmlspecialchars($entry->get('price'), ENT_QUOTES) ?>
                            <?php if ($entry->get('currency', '')): ?>
                                <?= htmlspecialchars($entry->get('currency'), ENT_QUOTES) ?>
                            <?php endif; ?>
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

            <?php if ($entry->get('features', '')): ?>
                <section class="entry-features">
                    <h2>Features</h2>
                    <ul>
                        <?php foreach (explode(',', $entry->get('features')) as $feature): ?>
                            <li><?= htmlspecialchars(trim($feature), ENT_QUOTES) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <?php if ($entry->get('inStock', '') === 'true'): ?>
                <div class="entry-status available">Available</div>
            <?php else: ?>
                <div class="entry-status unavailable">Not Available</div>
            <?php endif; ?>
        </article>

        <div class="entry-navigation">
            <a href="<?= $collection->url() ?>" class="back-link">&larr; Back to <?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></a>
        </div>
    </main>

    <?php echo snippet('footer', [], true) ?>
</body>
</html>
