/**
 * Keyboard movement between ticket rows. Enter follows the row link.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    var links = Array.prototype.slice.call(document.querySelectorAll('.ticket-row__link'));
    links.forEach(function (link, index) {
      var row = link.closest('tr');
      if (row) {
        row.addEventListener('click', function (event) {
          if (event.target.closest('a, button, input, select, label')) {
            return;
          }
          window.location.href = link.href;
        });
      }
      link.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
          event.preventDefault();
          var next = event.key === 'ArrowDown' ? links[index + 1] : links[index - 1];
          if (next) {
            next.focus();
          }
          return;
        }
        if (event.key === ' ') {
          event.preventDefault();
          window.location.href = link.href;
        }
      });
    });
  });
})();
