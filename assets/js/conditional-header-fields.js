(function (Drupal, once) {
  'use strict';

  // Header fields hidden when an accordion layout is selected. `container`
  // is the element that gets hidden (the field's wrapper, or the element
  // itself when no wrapper is wanted).
  const HEADER_FIELDS = [
    { selector: '[name*="[header][heading][subtitle]"]', useParent: true },
    { selector: '[name*="[header][heading][heading_tag]"]', useParent: true },
    { selector: '[name*="[header][header_options][show_in_jump_menu]"]', useParent: true },
    { selector: '.advanced-header-field__options-group', useParent: false },
  ];

  const LAYOUT_SELECTOR = '[name="layout_paragraphs[layout]"]:checked';
  const ACCORDION_LAYOUT_PATTERN = 'accordion';

  Drupal.behaviors.conditionalHeaderFields = {
    attach(context) {
      const layoutRadioButtons = once('conditional-header-fields', '[name="layout_paragraphs[layout]"]', context);
      if (!layoutRadioButtons.length) {
        return;
      }

      const form = layoutRadioButtons[0].closest('form') || context;
      const containers = this.getHeaderFieldContainers(form);
      const checked = form.querySelector(LAYOUT_SELECTOR);

      if (checked) {
        this.updateHeaderFieldVisibility(containers, checked.value);
      }

      layoutRadioButtons.forEach(radio => {
        radio.addEventListener('change', (event) => {
          this.updateHeaderFieldVisibility(containers, event.target.value);
        });
      });
    },

    /**
     * Find the elements to toggle for this form.
     */
    getHeaderFieldContainers(form) {
      return HEADER_FIELDS
        .map(({ selector, useParent }) => {
          const element = form.querySelector(selector);
          return element && useParent ? element.parentElement : element;
        })
        .filter(Boolean);
    },

    /**
     * Update visibility of header fields based on selected layout
     * @param {Element[]} containers - The elements to show or hide
     * @param {string} selectedLayout - The selected layout value
     */
    updateHeaderFieldVisibility(containers, selectedLayout) {
      const isAccordionLayout = selectedLayout.includes(ACCORDION_LAYOUT_PATTERN);

      containers.forEach(container => {
        container.toggleAttribute('hidden', isAccordionLayout);
      });
    }
  };
})(Drupal, once);
