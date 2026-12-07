(function () {
  'use strict';

  var form = document.getElementById('portal-open');
  if (!form) {
    return;
  }

  var steps = Array.prototype.slice.call(form.querySelectorAll('[data-portal-step]'));
  var current = parseInt(form.getAttribute('data-open-step') || '1', 10);
  if (current < 1 || current > steps.length) {
    current = 1;
  }

  function fields(step) {
    return Array.prototype.slice.call(step.querySelectorAll('input, select, textarea'));
  }

  function show(index) {
    current = index;
    steps.forEach(function (step, i) {
      var on = i + 1 === index;
      step.hidden = !on;
      fields(step).forEach(function (field) {
        if (field.name === 'website') {
          return;
        }
        if (on) {
          if (field.getAttribute('data-was-required') === '1') {
            field.required = true;
          }
        } else if (field.required) {
          field.setAttribute('data-was-required', '1');
          field.required = false;
        }
      });
    });
    var markers = document.querySelectorAll('.portal-steps li');
    Array.prototype.forEach.call(markers, function (item, i) {
      if (i + 1 === index) {
        item.setAttribute('aria-current', 'step');
      } else {
        item.removeAttribute('aria-current');
      }
    });
    var first = steps[index - 1].querySelector('input, select, textarea');
    if (first) {
      first.focus();
    }
  }

  function invalid(step) {
    var controls = fields(step).filter(function (field) {
      return field.name !== 'website' && !field.disabled;
    });
    for (var i = 0; i < controls.length; i++) {
      if (!controls[i].checkValidity()) {
        controls[i].focus();
        controls[i].reportValidity();
        return true;
      }
    }
    return false;
  }

  function askDuplicate(next) {
    var dialog = form.querySelector('[data-duplicate-dialog]');
    var body = new FormData();
    body.append('_csrf', form.querySelector('[name="_csrf"]').value);
    body.append('equipment_code', form.querySelector('[name="equipment_code"]').value);
    body.append('serial_number', form.querySelector('[name="serial_number"]').value);
    fetch(form.getAttribute('data-duplicate-url'), {
      method: 'POST',
      body: body,
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    }).then(function (response) {
      return response.json();
    }).then(function (data) {
      if (data && data.exists === true && form.querySelector('[data-confirm-duplicate]').value !== '1') {
        if (dialog) {
          dialog.hidden = false;
        }
        return;
      }
      next();
    }).catch(function () {
      next();
    });
  }

  form.addEventListener('click', function (event) {
    var next = event.target.closest('[data-step-next]');
    var back = event.target.closest('[data-step-back]');
    var go = event.target.closest('[data-duplicate-continue]');
    var stay = event.target.closest('[data-duplicate-back]');
    if (next) {
      event.preventDefault();
      var step = steps[current - 1];
      if (invalid(step)) {
        return;
      }
      if (current === 2) {
        askDuplicate(function () {
          show(current + 1);
        });
        return;
      }
      if (current < steps.length) {
        show(current + 1);
      }
    }
    if (back && current > 1) {
      event.preventDefault();
      show(current - 1);
    }
    if (go) {
      event.preventDefault();
      form.querySelector('[data-confirm-duplicate]').value = '1';
      var dialog = form.querySelector('[data-duplicate-dialog]');
      if (dialog) {
        dialog.hidden = true;
      }
      show(3);
    }
    if (stay) {
      event.preventDefault();
      var dialogBack = form.querySelector('[data-duplicate-dialog]');
      if (dialogBack) {
        dialogBack.hidden = true;
      }
      var serial = form.querySelector('[name="serial_number"]');
      if (serial) {
        serial.focus();
      }
    }
  });

  form.addEventListener('submit', function (event) {
    steps.forEach(function (step) {
      step.hidden = false;
      fields(step).forEach(function (field) {
        if (field.getAttribute('data-was-required') === '1') {
          field.required = true;
        }
      });
    });
    if (!form.checkValidity()) {
      event.preventDefault();
      for (var i = 0; i < steps.length; i++) {
        if (invalid(steps[i])) {
          show(i + 1);
          return;
        }
      }
      return;
    }
    var button = form.querySelector('[data-submit]');
    if (button) {
      button.disabled = true;
    }
  });

  show(current);
  var flagged = form.querySelector('[aria-invalid="true"]');
  if (flagged) {
    flagged.focus();
  }
})();
