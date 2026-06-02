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
<body class="home">
    <?php echo snippet('header', [], true) ?>

    <main class="container">
        <header class="hero">
            <h1><?= htmlspecialchars($page->title(), ENT_QUOTES) ?></h1>

            <?php if ($page->subtitle()): ?>
                <p class="subtitle"><?= htmlspecialchars($page->subtitle(), ENT_QUOTES) ?></p>
            <?php endif; ?>
        </header>

        <article class="content">
            <?= Str::markdown($page->content('content')) ?>
        </article>

        <?php if ($site->children()->count() > 0): ?>
            <section class="related-pages">
                <h2><?= __('other-pages') ?></h2>
                <div class="page-grid">
                    <?php foreach ($site->children() as $child): ?>
                        <?php if ($child->slug() !== $page->slug()): ?>
                            <a href="<?= $child->url() ?>" class="page-card">
                                <h3><?= htmlspecialchars($child->title(), ENT_QUOTES) ?></h3>
                                <?php if ($child->subtitle()): ?>
                                    <p><?= htmlspecialchars(Str::truncate($child->subtitle(), 100), ENT_QUOTES) ?></p>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <?php echo snippet('footer', [], true) ?>
</body>
</html>
