/**
 * @file
 * Mounts Nexus in the content model page with the config from Drupal.
 */

((Drupal, drupalSettings, once) => {
  Drupal.behaviors.drexus = {
    attach(context) {
      once('drexus', '[data-drexus-diagram]', context).forEach((element) => {
        if (typeof window.Nexus === 'undefined') {
          element.textContent = Drupal.t('The Nexus library is not installed.');
          return;
        }

        const settings = drupalSettings.drexus;

        window.Nexus.mount(element, { config: settings.config, title: settings.title, theme: 'light' }).catch((error) => {
          element.textContent = Drupal.t('Nexus could not draw the content model: @message', { '@message': error.message });
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
