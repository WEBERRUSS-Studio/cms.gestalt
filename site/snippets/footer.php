<footer class="site-footer">
    <div class="container">
        <div class="footer-inner">
            <div class="footer-brand">
                <a href="<?= url('/') ?>" class="footer-logo">gestalt</a>
                <p>cms for substance</p>
            </div>
            <div class="footer-links">
                <div class="footer-col">
                    <p class="footer-col-label"><?= __('footer-demo') ?></p>
                    <ul>
                        <li><a href="<?= url('/portfolio') ?>"><?= __('nav-portfolio') ?></a></li>
                        <li><a href="<?= url('/events') ?>"><?= __('nav-events') ?></a></li>
                        <li><a href="<?= url('/news') ?>"><?= __('nav-news') ?></a></li>
                        <li><a href="<?= url('/team') ?>">Team</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <p class="footer-col-label"><?= __('footer-cms') ?></p>
                    <ul>
                        <li><a href="<?= url('/about') ?>"><?= __('nav-about') ?></a></li>
                        <li><a href="<?= url('panel/') ?>"><?= __('footer-open-panel') ?></a></li>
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
<script src="<?= url('site/js/nav.js') ?>"></script>
