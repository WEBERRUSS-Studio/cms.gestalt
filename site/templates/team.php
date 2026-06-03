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
            <div class="team-grid">
                <?php foreach ($entries as $member): ?>
                    <article class="member-card">
                        <?php if ($member->get('image', '')): ?>
                            <div class="member-card-image">
                                <img src="<?= url($member->get('image')) ?>" alt="<?= htmlspecialchars($member->title(), ENT_QUOTES) ?>">
                            </div>
                        <?php endif; ?>

                        <div class="member-card-content">
                            <h2>
                                <a href="<?= $member->url() ?>"><?= htmlspecialchars($member->title(), ENT_QUOTES) ?></a>
                            </h2>

                            <?php if ($member->get('role', '')): ?>
                                <p class="member-card-role"><?= htmlspecialchars($member->get('role'), ENT_QUOTES) ?></p>
                            <?php endif; ?>

                            <?php if ($member->get('department', '')): ?>
                                <span class="member-card-department tag"><?= htmlspecialchars($member->get('department'), ENT_QUOTES) ?></span>
                            <?php endif; ?>

                            <?php if ($member->get('excerpt', '')): ?>
                                <p class="member-card-excerpt"><?= htmlspecialchars($member->get('excerpt'), ENT_QUOTES) ?></p>
                            <?php endif; ?>

                            <?php if ($member->get('email', '')): ?>
                                <a href="mailto:<?= htmlspecialchars($member->get('email'), ENT_QUOTES) ?>" class="contact-link">Contact</a>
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
