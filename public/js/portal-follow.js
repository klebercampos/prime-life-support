(function () {
  'use strict';

  document.querySelectorAll('[data-submit]').forEach(function (button) {
    var form = button.closest('form');
    if (!form) {
      return;
    }
    form.addEventListener('submit', function () {
      button.disabled = true;
    });
  });

  document.querySelectorAll('[data-copy]').forEach(function (button) {
    button.addEventListener('click', function () {
      var target = document.getElementById(button.getAttribute('data-copy-target') || '');
      var status = button.parentElement ? button.parentElement.querySelector('[data-copy-status]') : null;
      var text = target ? target.textContent.trim() : '';
      if (text === '' || !navigator.clipboard) {
        return;
      }
      navigator.clipboard.writeText(text).then(function () {
        if (status) {
          status.textContent = button.getAttribute('data-copied') || '';
        }
      });
    });
  });

  document.querySelectorAll('[data-resend]').forEach(function (button) {
    var seconds = parseInt(button.getAttribute('data-cooldown') || '0', 10);
    var note = button.form ? button.form.querySelector('[data-resend-note]') : null;
    if (seconds <= 0) {
      return;
    }
    button.disabled = true;
    if (note) {
      note.hidden = false;
    }
    window.setTimeout(function () {
      button.disabled = false;
      if (note) {
        note.hidden = true;
      }
    }, seconds * 1000);
  });
})();
