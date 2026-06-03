<?php $locale = $locale ?? $site->option('site.language', 'en'); ?>
<!DOCTYPE html>
<html lang="<?= $locale ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= htmlspecialchars($collection->name() . ' - ' . $site->option('site.description', ''), ENT_QUOTES) ?>">
    <title><?= htmlspecialchars($collection->name(), ENT_QUOTES) ?> - <?= htmlspecialchars($site->option('site.title', 'My Website'), ENT_QUOTES) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Martian+Mono:wght@300&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= url('style.css') ?>">
</head>
<body class="collection">
    <?php echo snippet('header', [], true) ?>

    <main class="container">
        <header class="collection-header">
            <h1><?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></h1>
            <p><?= _n('entry-count-singular', 'entry-count-plural', count($entries), ['count' => count($entries)]) ?></p>
        </header>

        <?php if ($entries->isEmpty()): ?>
            <div class="empty-state">
                <p><?= __('no-entries') ?></p>
            </div>
        <?php else: ?>
            <div class="entry-list">
                <?php foreach ($entries as $item): ?>
                    <article class="entry-card">
                        <?php if ($item->get('image', '')): ?>
                            <div class="entry-image">
                                <img src="<?= url($item->get('image')) ?>" alt="<?= htmlspecialchars($item->title(), ENT_QUOTES) ?>">
                            </div>
                        <?php endif; ?>

                        <div class="entry-content">
                            <h2>
                                <a href="<?= $item->url() ?>"><?= htmlspecialchars($item->title(), ENT_QUOTES) ?></a>
                            </h2>

                            <?php if ($item->get('client', '')): ?>
                                <p class="entry-client"><strong>Client:</strong> <?= htmlspecialchars($item->get('client'), ENT_QUOTES) ?></p>
                            <?php endif; ?>

                            <?php if ($item->get('projectType', '')): ?>
                                <span class="entry-type tag"><?= htmlspecialchars($item->get('projectType'), ENT_QUOTES) ?></span>
                            <?php endif; ?>

                            <?php if ($item->get('excerpt', '')): ?>
                                <p class="entry-excerpt"><?= htmlspecialchars($item->get('excerpt'), ENT_QUOTES) ?></p>
                            <?php endif; ?>

                            <?php if ($item->tags()): ?>
                                <div class="entry-tags">
                                    <?php foreach ($item->tags() as $tag): ?>
                                        <span class="tag"><?= htmlspecialchars($tag, ENT_QUOTES) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <?php echo snippet('footer', [], true) ?>
</body>
</html>
