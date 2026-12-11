/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Marks the tabs of a form that hold an invalid field, and after a failed submit opens the first
 * of them and moves the focus to its first invalid field (WCAG 3.3.1).
 *
 * Joomla's validator marks fields with aria-invalid="true"; this only follows those marks.
 */
(() => {
  'use strict';

  const update = (form) => {
    form.querySelectorAll('joomla-tab-element').forEach((panel) => {
      const invalid = panel.querySelector('[aria-invalid="true"]') !== null;

      form.querySelectorAll(`button[aria-controls="${CSS.escape(panel.id)}"]`).forEach((button) => {
        button.classList.toggle('jed-tab-invalid', invalid);

        let note = button.querySelector('.jed-tab-invalid-note');

        if (invalid && !note) {
          note = document.createElement('span');
          note.className = 'jed-tab-invalid-note';
          note.innerHTML = '<span class="jed-tab-invalid-mark" aria-hidden="true">!</span>'
            + `<span class="visually-hidden"> (${Joomla.Text._('COM_JED_TAB_HAS_ERRORS')})</span>`;
          button.appendChild(note);
        } else if (!invalid && note) {
          note.remove();
        }
      });
    });
  };

  const showFirstError = (form) => {
    const field = form.querySelector('joomla-tab-element [aria-invalid="true"]');

    if (!field) {
      return;
    }

    const panel = field.closest('joomla-tab-element');
    const button = form.querySelector(`button[role="tab"][aria-controls="${CSS.escape(panel.id)}"]`);

    if (button && button.getAttribute('aria-selected') !== 'true') {
      button.click();
    }

    field.focus();
  };

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form.form-validate').forEach((form) => {
      if (!form.querySelector('joomla-tab')) {
        return;
      }

      new MutationObserver(() => update(form)).observe(form, {
        subtree: true,
        attributes: true,
        attributeFilter: ['aria-invalid'],
      });

      // Joomla re-checks a checkbox group only on submit, so a ticked box would leave the mark.
      form.addEventListener('change', ({ target }) => {
        const group = target.closest('fieldset[aria-invalid="true"]');

        if (group && document.formvalidator) {
          document.formvalidator.validate(group);
        }
      });

      // Joomla's validator runs on the submit button's click; this runs after it.
      form.querySelectorAll('button[type="submit"].validate, input[type="submit"].validate').forEach((button) => {
        button.addEventListener('click', () => setTimeout(() => {
          update(form);
          showFirstError(form);
        }));
      });

      update(form);
    });
  });
})();
