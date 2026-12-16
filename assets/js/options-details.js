(function (Drupal) {
  'use strict';

  // Keeps the options details from starting a layout paragraphs drag. The
  // options group has `pointer-events: none`, so grabbing it reports the
  // details element itself as the handle.
  Drupal.registerLpbMoveError((settings, el, source, handle) => {
    if (handle.closest('.layout-options, .region-options')) {
      return 'Disable dragging for options elements.';
    }
  }, 'moves');
})(Drupal);
