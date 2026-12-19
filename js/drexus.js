/**
 * @file
 * Mounts Nexus in the content model page with the config from Drupal.
 */

((Drupal, drupalSettings, once) => {
  /**
   * Shows an error message in place of the diagram element.
   *
   * Nexus can leave an empty shadow root on the element after a failed mount,
   * which hides any text written into the element itself.
   *
   * @param {HTMLElement} element  The diagram element.
   * @param {string}      text     The message text.
   */
  function showError(element, text) {
    const message = document.createElement('div');
    message.className = 'messages messages--error';
    message.setAttribute('role', 'alert');
    message.textContent = text;
    element.before(message);
    element.hidden = true;
  }

  Drupal.behaviors.drexus = {
    attach(context) {
      once('drexus', '[data-drexus-diagram]', context).forEach((element) => {
        if (typeof window.Nexus === 'undefined') {
          showError(element, Drupal.t('The Nexus library is not installed.'));
          return;
        }

        const settings = drupalSettings.drexus;

        window.Nexus.mount(element, {
          config: settings.config,
          title: settings.title,
          theme: 'light',
        }).catch((error) => {
          showError(
            element,
            Drupal.t('Nexus could not draw the content model: @message', {
              '@message': error.message,
            }),
          );
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
