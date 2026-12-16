(function (Drupal) {
  'use strict';

  // Keeps the options toggle from starting a layout paragraphs drag.
  Drupal.registerLpbMoveError((settings, el, source, handle) => {
    if (handle.closest('.layout-options__label, .region-options__label')) {
      return 'Disable dragging for options summary elements.';
    }
  }, 'moves');
})(Drupal);
