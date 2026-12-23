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

  it('passes the saved layout and the links', () => {
    window.Nexus = { mount: jest.fn(() => Promise.resolve({})) };
    const layout = { 'node.article': { x: 1, y: 2 } };
    const links = { 'node.article': { url: '/edit', label: 'Edit' } };
    global.drupalSettings.drexus = { ...settings, layout, links };

    Drupal.behaviors.drexus.attach(document);

    expect(window.Nexus.mount.mock.calls[0][1]).toEqual({
      config: settings.config,
      title: 'My site',
      layout,
      links,
    });
  });

  it.each([
    ['without annotations', {}],
    ['with annotations', { annotations: { nodes: [{ id: 'crm' }] } }],
  ])('compares with the later config %s', async (_, extra) => {
    const compareConfig = jest.fn();
    const mounted = Promise.resolve({ compareConfig });
    window.Nexus = { mount: jest.fn(() => mounted) };
    const config = { 'node.type.page': { name: 'Page' } };
    const compare = { config, title: 'Sync directory' };
    global.drupalSettings.drexus = { ...settings, ...extra, compare };

    Drupal.behaviors.drexus.attach(document);
    await mounted;

    expect(window.Nexus.mount.mock.calls[0][1].compare).toBeUndefined();
    expect(compareConfig).toHaveBeenCalledTimes(1);
    expect(compareConfig).toHaveBeenCalledWith(config, {
      title: 'Sync directory',
      ...extra,
    });
  });

  describe('layout form', () => {
    /**
     * Mounts a diagram beside the form, submits the form and returns the event.
     *
     * @param {Function} getDocument  Returns the open diagram.
     * @return {Promise<Event>} The submit event.
     */
    async function submit(getDocument) {
      const mounted = Promise.resolve({ getDocument });
      window.Nexus = { mount: jest.fn(() => mounted) };
      document.body.innerHTML =
        '<form><input type="hidden" data-drexus-layout></form><div data-drexus-diagram></div>';

      Drupal.behaviors.drexus.attach(document);
      await mounted;

      const event = new Event('submit', { cancelable: true });
      document.querySelector('form').dispatchEvent(event);

      return event;
    }

    it('sends the layout of the open diagram', async () => {
      const layout = { 'node.article': { x: 1, y: 2 } };
      const event = await submit(() => ({ title: 'My site', layout }));

      expect(event.defaultPrevented).toBe(false);
      expect(document.querySelector('[data-drexus-layout]').value).toBe(
        JSON.stringify(layout),
      );
    });

    it('sends nothing when Nexus has no document to give', async () => {
      const event = await submit(() => {
        throw new Error('A comparison is open.');
      });

      expect(event.defaultPrevented).toBe(true);
      expect(document.querySelector('[role="alert"]').textContent).toBe(
        'The layout was not saved: A comparison is open.',
      );
      expect(document.querySelector('[data-drexus-diagram]').hidden).toBe(
        false,
      );
    });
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
