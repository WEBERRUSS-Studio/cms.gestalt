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
                        <div class="entry-content">
                            <h2>
                                <a href="<?= $item->url() ?>"><?= htmlspecialchars($item->title(), ENT_QUOTES) ?></a>
                            </h2>

                            <?php if ($item->get('date', '')): ?>
                                <time class="entry-date" datetime="<?= htmlspecialchars($item->get('date'), ENT_QUOTES) ?>">
                                    <?= formatDate($item->get('date')) ?>
                                </time>
                            <?php endif; ?>

                            <?php if ($item->get('excerpt', '')): ?>
                                <p class="entry-excerpt"><?= htmlspecialchars($item->get('excerpt'), ENT_QUOTES) ?></p>
                            <?php endif; ?>

                            <a href="<?= $item->url() ?>" class="read-more"><?= __('read-more') ?> &rarr;</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <?php echo snippet('footer', [], true) ?>
</body>
</html>
