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

        <article class="entry-single team-member">
            <header class="entry-header member-header">
                <?php if ($entry->get('image', '')): ?>
                    <div class="member-image">
                        <img src="<?= url($entry->get('image')) ?>" alt="<?= htmlspecialchars($entry->title(), ENT_QUOTES) ?>">
                    </div>
                <?php endif; ?>

                <h1><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></h1>

                <div class="entry-meta">
                    <?php if ($entry->get('role', '')): ?>
                        <span class="member-role tag"><?= htmlspecialchars($entry->get('role'), ENT_QUOTES) ?></span>
                    <?php endif; ?>

                    <?php if ($entry->get('department', '')): ?>
                        <span class="member-department tag"><?= htmlspecialchars($entry->get('department'), ENT_QUOTES) ?></span>
                    <?php endif; ?>
                </div>

                <?php if ($entry->excerpt()): ?>
                    <p class="member-excerpt"><?= htmlspecialchars($entry->excerpt(), ENT_QUOTES) ?></p>
                <?php endif; ?>

                <div class="member-contact">
                    <?php if ($entry->get('email', '')): ?>
                        <a href="mailto:<?= htmlspecialchars($entry->get('email'), ENT_QUOTES) ?>" class="btn btn-primary">
                            Email <?= htmlspecialchars(explode('@', $entry->get('email'))[0], ENT_QUOTES) ?>
                        </a>
                    <?php endif; ?>

                    <?php if ($entry->get('phone', '')): ?>
                        <p class="member-phone">
                            <strong>Phone:</strong> <?= htmlspecialchars($entry->get('phone'), ENT_QUOTES) ?>
                        </p>
                    <?php endif; ?>
                </div>
            </header>

            <div class="entry-content">
                <?= Str::markdown($entry->get('content')) ?>
            </div>

            <?php if ($entry->tags()): ?>
                <section class="member-skills">
                    <h2>Skills & Expertise</h2>
                    <div class="entry-tags">
                        <?php foreach ($entry->tags() as $tag): ?>
                            <span class="tag"><?= htmlspecialchars($tag, ENT_QUOTES) ?></span>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </article>

        <div class="entry-navigation">
            <a href="<?= $collection->url() ?>" class="back-link">&larr; Back to <?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></a>
        </div>
    </main>

    <?php echo snippet('footer', [], true) ?>
</body>
</html>
