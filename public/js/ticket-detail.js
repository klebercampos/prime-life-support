(function () {
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-copy-target]');
        if (!button) {
            return;
        }
        var node = document.getElementById(button.getAttribute('data-copy-target') || '');
        var value = node ? (node.textContent || '').trim() : '';
        if (value === '' || !navigator.clipboard || !navigator.clipboard.writeText) {
            return;
        }
        var original = button.textContent;
        navigator.clipboard.writeText(value).then(function () {
            button.textContent = button.getAttribute('data-copied-label') || original;
            window.setTimeout(function () {
                button.textContent = original;
            }, 1600);
        });
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.getAttribute) {
            return;
        }
        var message = form.getAttribute('data-confirm');
        if (!message) {
            return;
        }
        if (!window.confirm(message)) {
            event.preventDefault();
        }
    });
}());
