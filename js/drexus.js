/**
 * @file
 * Drexus behaviors.
 */

/**
 * @param {Object} Drupal  The Drupal object.
 */
((Drupal) => {
  Drupal.behaviors.drexus = {
    formatLoadTime(date) {
      return `Page loaded: ${date.toLocaleString()}`;
    },
    attach(context) {
      const elements = context.querySelectorAll(
        '[data-drexus-time]:not(.drexus-processed)',
      );

      elements.forEach((element) => {
        element.classList.add('drexus-processed');
        element.textContent = this.formatLoadTime(new Date());
      });
    },
  };
})(Drupal);
