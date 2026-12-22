/**
 * @file
 * Tests for the Drexus behavior.
 */

describe('Drupal.behaviors.drexus', () => {
  const settings = {
    config: { 'node.type.article': { type: 'article', name: 'Article' } },
    title: 'My site',
  };

  beforeEach(() => {
    global.Drupal = {
      behaviors: {},
      t: (text, args = {}) =>
        Object.keys(args).reduce(
          (result, key) => result.replaceAll(key, args[key]),
          text,
        ),
    };
    global.drupalSettings = { drexus: settings };

    // Mirrors core/once: returns each matching element once per id.
    const seen = new Set();
    global.once = (id, selector, context) =>
      Array.from(context.querySelectorAll(selector)).filter((element) => {
        if (seen.has(element)) {
          return false;
        }
        seen.add(element);
        return true;
      });

    // Re-executes the IIFE so each test registers the behavior against fresh
    // globals.
    jest.isolateModules(() => {
      require('./drexus.js');
    });

    document.body.innerHTML = '<div data-drexus-diagram></div>';
  });

  afterEach(() => {
    delete global.Drupal;
    delete global.drupalSettings;
    delete global.once;
    delete window.Nexus;
    document.documentElement.className = '';
  });

  it('mounts Nexus with the config and title from drupalSettings', () => {
    window.Nexus = { mount: jest.fn(() => Promise.resolve({})) };

    Drupal.behaviors.drexus.attach(document);

    const element = document.querySelector('[data-drexus-diagram]');
    expect(element.hidden).toBe(false);
    expect(window.Nexus.mount).toHaveBeenCalledTimes(1);
    expect(window.Nexus.mount).toHaveBeenCalledWith(element, {
      config: settings.config,
      title: 'My site',
    });
  });

  it.each([
    ['dark for a dark page', ['dark-mode'], 'dark-mode', 'dark'],
    [
      'dark for any class of the theme',
      ['dark-mode', 'gin--dark-mode'],
      'gin--dark-mode',
      'dark',
    ],
    ['light for a light page', ['dark-mode'], '', 'light'],
    ['light for a theme with no dark mode', [], 'dark-mode', 'light'],
  ])('passes %s', (_, darkModeClasses, rootClass, theme) => {
    window.Nexus = { mount: jest.fn(() => Promise.resolve({})) };
    global.drupalSettings.drexus = { ...settings, darkModeClasses };
    document.documentElement.className = rootClass;

    Drupal.behaviors.drexus.attach(document);

    expect(window.Nexus.mount.mock.calls[0][1].theme).toBe(theme);
  });

  it('leaves the theme to Nexus for an unsupported admin theme', () => {
    window.Nexus = { mount: jest.fn(() => Promise.resolve({})) };
    document.documentElement.className = 'dark-mode';

    Drupal.behaviors.drexus.attach(document);

    expect(window.Nexus.mount.mock.calls[0][1]).not.toHaveProperty('theme');
  });

  it('passes the annotations of modules', () => {
    window.Nexus = { mount: jest.fn(() => Promise.resolve({})) };
    const annotations = { nodes: [{ id: 'crm', kind: 'api', label: 'CRM' }] };
    global.drupalSettings.drexus = { ...settings, annotations };

    Drupal.behaviors.drexus.attach(document);

    expect(window.Nexus.mount.mock.calls[0][1]).toEqual({
      config: settings.config,
      title: 'My site',
      annotations,
    });
  });

  it('leaves the annotations out when there are none', () => {
    window.Nexus = { mount: jest.fn(() => Promise.resolve({})) };

    Drupal.behaviors.drexus.attach(document);

    expect(window.Nexus.mount.mock.calls[0][1]).not.toHaveProperty(
      'annotations',
    );
  });

  it('mounts Nexus once when the behavior attaches again', () => {
    window.Nexus = { mount: jest.fn(() => Promise.resolve({})) };

    Drupal.behaviors.drexus.attach(document);
    Drupal.behaviors.drexus.attach(document);

    expect(window.Nexus.mount).toHaveBeenCalledTimes(1);
  });

  it.each(['install-it', 'install-it --replace'])(
    'reports a missing Nexus library before the element, with the command "%s"',
    (installCommand) => {
      global.drupalSettings.drexus = { ...settings, installCommand };

      Drupal.behaviors.drexus.attach(document);

      const element = document.querySelector('[data-drexus-diagram]');
      expect(element.hidden).toBe(true);

      const message = element.previousElementSibling;
      expect(message.getAttribute('role')).toBe('alert');
      expect(message.classList.contains('messages--error')).toBe(true);
      expect(message.textContent).toBe(
        `The Nexus library is not installed. Run "drush ${installCommand}" or "vendor/bin/dr ${installCommand}", or see the status report.`,
      );
    },
  );

  it.each([
    ['before Nexus attaches a shadow root', false],
    ['after Nexus attaches a shadow root', true],
  ])(
    'reports a rejected mount before the element %s',
    async (_, attachShadow) => {
      let rejection;
      window.Nexus = {
        mount: jest.fn((element) => {
          if (attachShadow) {
            element.attachShadow({ mode: 'open' });
          }
          rejection = Promise.reject(new Error('Unknown option'));
          return rejection;
        }),
      };

      Drupal.behaviors.drexus.attach(document);
      await rejection.catch(() => {});
      await Promise.resolve();

      const element = document.querySelector('[data-drexus-diagram]');
      expect(element.textContent).toBe('');
      expect(element.hidden).toBe(true);
      expect(element.previousElementSibling.textContent).toBe(
        'Nexus could not draw the content model: Unknown option',
      );
    },
  );

  it('leaves pages without the diagram element alone', () => {
    window.Nexus = { mount: jest.fn(() => Promise.resolve({})) };
    document.body.innerHTML = '<div></div>';

    Drupal.behaviors.drexus.attach(document);

    expect(window.Nexus.mount).not.toHaveBeenCalled();
  });
});
