(() => {
    
    var toggle = document.getElementById('nav-toggle');
    var menu = document.getElementById('nav-menu');
    if (!toggle || !menu) return;

    var openLabel = toggle.getAttribute('aria-label') || 'Open menu';
    var closeLabel;

    // Derive close label from open label (swap "Open"/"Close")
    closeLabel = openLabel.replace(/open|Open/i, (m) => m.charAt(0) === 'O' ? 'Close' : 'close');

    toggle.addEventListener('click', function () {
        var expanded = this.getAttribute('aria-expanded') === 'true';
        var newState = expanded ? 'false' : 'true';
        this.setAttribute('aria-expanded', newState);
        this.setAttribute('aria-label', expanded ? openLabel : closeLabel);
        menu.classList.toggle('is-open');
        if (newState === 'true') {
            var firstLink = menu.querySelector('a');
            if (firstLink) firstLink.focus();
        }
    });

    // Close menu on escape
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && menu.classList.contains('is-open')) {
            toggle.click();
            toggle.focus();
        }
    });

    // Close menu when a nav link is clicked (mobile)
    menu.addEventListener('click', (e) => {
        var link = e.target.closest('a');
        if (link && window.innerWidth <= 768) {
            toggle.click();
        }
    });
})();
