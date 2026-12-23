/**
 * @file
 * Mounts Nexus in the content model page with the config from Drupal.
 */

((Drupal, drupalSettings, once) => {
  /**
   * Shows an error message before an element.
   *
   * @param {HTMLElement} element  The element.
   * @param {string}      text     The message text.
   */
  function showMessage(element, text) {
    const message = document.createElement('div');
    message.className = 'messages messages--error';
    message.setAttribute('role', 'alert');
    message.textContent = text;
    element.before(message);
  }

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
    showMessage(element, text);
    element.hidden = true;
  }

  /**
   * Returns the Nexus theme that matches the admin page.
   *
   * @param {string[] | undefined} darkModeClasses
   * The classes that the admin theme sets on the root element in dark mode, or
   * undefined for a theme that is not supported.
   * @return {string | undefined}
   * The 'dark' or 'light' theme, or undefined to leave the choice to Nexus.
   */
  function pageTheme(darkModeClasses) {
    if (!darkModeClasses) {
      return undefined;
    }

    const dark = darkModeClasses.some((name) =>
      document.documentElement.classList.contains(name),
    );

    return dark ? 'dark' : 'light';
  }

  /**
   * Returns the options that Nexus takes from the settings of the page.
   *
   * @param {Object} settings  The settings of the module.
   * @return {Object} The options of Nexus.mount().
   */
  function mountOptions(settings) {
    const options = { config: settings.config, title: settings.title };
    const theme = pageTheme(settings.darkModeClasses);

    if (theme) {
      options.theme = theme;
    }

    ['annotations', 'layout', 'links'].forEach((name) => {
      if (settings[name]) {
        options[name] = settings[name];
      }
    });

    return options;
  }

  /**
   * Compares the open diagram with the config that the settings hold.
   *
   * @param {Object} nexus     The mounted Nexus.
   * @param {Object} settings  The settings of the module.
   */
  function compare(nexus, settings) {
    const options = { title: settings.compare.title };

    // Annotations add computed fields, which would count as removed.
    if (settings.annotations) {
      options.annotations = settings.annotations;
    }

    nexus.compareConfig(settings.compare.config, options);
  }

  /**
   * Fills the form that saves the layout when it is submitted.
   *
   * @param {Object} nexus  The mounted Nexus.
   */
  function fillLayoutForm(nexus) {
    const input = document.querySelector('[data-drexus-layout]');

    if (!input) {
      return;
    }

    input.form.addEventListener('submit', (event) => {
      try {
        input.value = JSON.stringify(nexus.getDocument().layout);
      } catch (error) {
        event.preventDefault();
        showMessage(
          input.form,
          Drupal.t('The layout was not saved: @message', {
            '@message': error.message,
          }),
        );
      }
    });
  }

  Drupal.behaviors.drexus = {
    attach(context) {
      once('drexus', '[data-drexus-diagram]', context).forEach((element) => {
        const settings = drupalSettings.drexus;

        if (typeof window.Nexus === 'undefined') {
          showError(
            element,
            Drupal.t(
              'The Nexus library is not installed. Run "drush @command" or "vendor/bin/dr @command", or see the status report.',
              { '@command': settings.installCommand },
            ),
          );
          return;
        }

        window.Nexus.mount(element, mountOptions(settings))
          .then((nexus) => {
            if (settings.compare) {
              compare(nexus, settings);
            }

            fillLayoutForm(nexus);
          })
          .catch((error) => {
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
