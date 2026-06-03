<footer class="site-footer">
    <div class="container">
        <div class="footer-inner">
            <div class="footer-brand">
                <a href="<?= url('/') ?>" class="footer-logo">gestalt</a>
                <p>cms for substance</p>
            </div>
            <div class="footer-links">
                <div class="footer-col">
                    <p class="footer-col-label">Demo</p>
                    <ul>
                        <li><a href="<?= url('/portfolio') ?>">Portfolio</a></li>
                        <li><a href="<?= url('/events') ?>">Events</a></li>
                        <li><a href="<?= url('/news') ?>">News</a></li>
                        <li><a href="<?= url('/team') ?>">Team</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <p class="footer-col-label">CMS</p>
                    <ul>
                        <li><a href="<?= url('/about') ?>">Features</a></li>
                        <li><a href="<?= url('panel/') ?>">Panel öffnen</a></li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; <?= date('Y') ?> gestalt</p>
            <p><?= __('built-with') ?></p>
        </div>
    </div>
</footer>
