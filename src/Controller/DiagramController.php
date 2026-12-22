<?php

declare(strict_types=1);

namespace Drupal\drexus\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Config\ConfigDirectoryNotDefinedException;
use Drupal\Core\Config\StorageException;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Drupal\Core\Utility\Error;
use Drupal\drexus\NexusLibrary;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Draws the site's content model with Nexus.
 *
 * @phpstan-consistent-constructor
 */
class DiagramController extends ControllerBase {

  /**
   * The keys that the Nexus parser reads from a bundle's config.
   */
  protected const BUNDLE_KEYS = ['name', 'label', 'description'];

  /**
   * The keys that the Nexus parser reads, per config name prefix.
   *
   * A dot separates the levels of a nested key.
   */
  protected const KEYS = [
    'node.type.' => self::BUNDLE_KEYS,
    'taxonomy.vocabulary.' => self::BUNDLE_KEYS,
    'media.type.' => self::BUNDLE_KEYS,
    'paragraphs.paragraphs_type.' => self::BUNDLE_KEYS,
    'block_content.type.' => self::BUNDLE_KEYS,
    'field.storage.' => [
      'entity_type',
      'field_name',
      'type',
      'cardinality',
      'settings.target_type',
      'settings.allowed_values',
      'settings.allowed_values_function',
    ],
    'field.field.' => [
      'entity_type',
      'bundle',
      'field_name',
      'field_type',
      'label',
      'description',
      'required',
      'translatable',
      'default_value',
      'settings.handler_settings.target_bundles',
      'settings.handler_settings.negate',
    ],
  ];

  /**
   * The supported admin themes, with their dark mode classes on the root.
   *
   * A theme with no class has no dark mode. A theme with a class also covers
   * its sub-themes.
   */
  protected const DARK_MODE_CLASSES = [
    'claro' => [],
    // Early Drupal 11.4 releases set the Gin class.
    'default_admin' => ['dark-mode', 'gin--dark-mode'],
    'gin' => ['gin--dark-mode'],
  ];

  /**
   * The query parameter that selects the config source.
   */
  protected const SOURCE_PARAMETER = 'source';

  /**
   * The value of the query parameter that selects the sync directory.
   */
  protected const SOURCE_SYNC = 'sync';

  /**
   * Constructs a DiagramController.
   *
   * @param \Drupal\Core\Config\StorageInterface $activeStorage
   *   The active config storage.
   * @param \Closure(): \Drupal\Core\Config\StorageInterface $syncStorage
   *   Returns the storage of the config sync directory. It throws when the
   *   directory is not defined or its extension list is malformed.
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager.
   * @param string $root
   *   The Drupal root.
   */
  public function __construct(
    protected StorageInterface $activeStorage,
    protected \Closure $syncStorage,
    protected ThemeManagerInterface $themeManager,
    protected string $root,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.storage'),
      static fn(): StorageInterface => $container->get('config.storage.sync'),
      $container->get('theme.manager'),
      (string) $container->getParameter('app.root'),
    );
  }

  /**
   * Renders the source switch and the diagram of the selected source.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function diagram(Request $request): array {
    // InputBag::get() throws on an array value.
    $sync = ($request->query->all()[self::SOURCE_PARAMETER] ?? NULL) === self::SOURCE_SYNC;

    $build = [
      'switch' => $this->sourceSwitch($sync),
      '#attached' => ['library' => ['drexus/page']],
      '#cache' => [
        'contexts' => ['url.query_args:' . self::SOURCE_PARAMETER],
        // No cache tag covers the config list, the files in the sync directory
        // or the data that annotation hooks read.
        'max-age' => 0,
      ],
    ];

    $config = $sync ? $this->syncConfig() : $this->activeConfig();

    if ($config instanceof TranslatableMarkup) {
      $build['source'] = $this->message('error', $config);

      return $build;
    }

    $title = (string) $this->config('system.site')->get('name');

    if ($sync) {
      $build['source'] = $this->message('warning', $this->t('This is the config in the sync directory, not the live content model. The site uses it only after a config import.'));
      // An exported diagram carries its title, but not the message on the page.
      // A placeholder of t() would escape the site name, and Nexus shows the
      // title as plain text.
      $title = sprintf('%s: %s', $this->t('Sync'), $title);
    }
    else {
      $build['source'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('This is the active config: the content model that the site uses now.'),
      ];
    }

    $build['diagram'] = $this->diagramElement($config, $title);

    return $build;
  }

  /**
   * Returns the links that switch between the config sources.
   *
   * @param bool $sync
   *   Whether the page shows the sync directory.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function sourceSwitch(bool $sync): array {
    $current = ['aria-current' => 'page'];

    return [
      '#type' => 'html_tag',
      '#tag' => 'nav',
      '#attributes' => ['class' => ['drexus-source'], 'aria-label' => $this->t('Config source')],
      'links' => [
        '#theme' => 'links',
        '#links' => [
          'active' => [
            'title' => $this->t('Active'),
            'url' => Url::fromRoute('drexus.diagram'),
            'attributes' => $sync ? [] : $current,
          ],
          'sync' => [
            'title' => $this->t('Sync'),
            'url' => Url::fromRoute('drexus.diagram', [], ['query' => [self::SOURCE_PARAMETER => self::SOURCE_SYNC]]),
            'attributes' => $sync ? $current : [],
          ],
        ],
        '#attributes' => ['class' => ['drexus-source__links']],
      ],
    ];
  }

  /**
   * Returns a message in the style of the theme.
   *
   * @param string $type
   *   The message type: 'warning' or 'error'.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $text
   *   The text of the message.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function message(string $type, TranslatableMarkup $text): array {
    return [
      '#theme' => 'status_messages',
      '#message_list' => [$type => [$text]],
      '#status_headings' => [
        'warning' => $this->t('Warning message'),
        'error' => $this->t('Error message'),
      ],
    ];
  }

  /**
   * Returns the element that Nexus mounts into, with its settings.
   *
   * @param array<string, array<string, mixed>> $config
   *   The content model config, keyed by config name.
   * @param string $title
   *   The title of the diagram.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function diagramElement(array $config, string $title): array {
    $settings = ['config' => $config, 'title' => $title, 'installCommand' => NexusLibrary::installCommand($this->root)];

    $annotations = $this->annotations();

    if ($annotations !== []) {
      $settings['annotations'] = $annotations;
    }

    $dark_mode_classes = $this->darkModeClasses();

    if ($dark_mode_classes !== NULL) {
      $settings['darkModeClasses'] = $dark_mode_classes;
    }

    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'class' => ['drexus-diagram'],
        'data-drexus-diagram' => TRUE,
      ],
      '#attached' => [
        'library' => ['drexus/diagram'],
        'drupalSettings' => ['drexus' => $settings],
      ],
    ];
  }

  /**
   * Returns the annotations that modules add to the diagram.
   *
   * @return array<string, array<int|string, mixed>>
   *   The 'nodes', 'edges' and 'computed_fields' that hold items. Any other key
   *   is left out.
   *
   * @see hook_drexus_annotations_alter()
   */
  protected function annotations(): array {
    $annotations = ['nodes' => [], 'edges' => [], 'computed_fields' => []];
    $this->moduleHandler()->alter('drexus_annotations', $annotations);

    if (!is_array($annotations)) {
      return [];
    }

    $computed_fields = $annotations['computed_fields'] ?? [];

    // A list with a gap in its keys encodes as a JSON object, and Nexus skips
    // a list that is not a JSON array.
    $annotations = array_filter([
      'nodes' => $this->reindex($annotations['nodes'] ?? []),
      'edges' => $this->reindex($annotations['edges'] ?? []),
      'computed_fields' => is_array($computed_fields) ? array_filter(array_map($this->reindex(...), $computed_fields)) : [],
    ]);

    $error = $this->jsonError(['annotations' => $annotations]);

    if ($error !== NULL) {
      $this->getLogger('drexus')->warning('The content model diagram left out the annotations of modules, because they cannot be encoded as JSON: @error', ['@error' => $error]);

      return [];
    }

    return $annotations;
  }

  /**
   * Returns the error of encoding settings of the module as JSON.
   *
   * 1 value that JSON can't hold empties drupalSettings for the whole page.
   *
   * @param array<string, mixed> $settings
   *   The settings, keyed as in drupalSettings.drexus.
   *
   * @return string|null
   *   The error, or NULL when JSON can hold the settings.
   */
  protected function jsonError(array $settings): ?string {
    // Nest the settings as deep as drupalSettings does, because JSON encoding
    // has a depth limit.
    Json::encode(['drexus' => $settings]);

    return json_last_error() === JSON_ERROR_NONE ? NULL : json_last_error_msg();
  }

  /**
   * Returns the values of a list with sequential keys.
   *
   * @param mixed $list
   *   The list.
   *
   * @return array<int, mixed>
   *   The values, or an empty array when the list is not an array.
   */
  protected function reindex(mixed $list): array {
    return is_array($list) ? array_values($list) : [];
  }

  /**
   * Returns the dark mode classes of the theme that renders the page.
   *
   * @return string[]|null
   *   The classes, an empty array for a theme with no dark mode, or NULL for
   *   a theme that is not supported.
   */
  protected function darkModeClasses(): ?array {
    $theme = $this->themeManager->getActiveTheme();
    $name = $theme->getName();

    if (isset(self::DARK_MODE_CLASSES[$name])) {
      return self::DARK_MODE_CLASSES[$name];
    }

    // Base themes are listed from the nearest parent to the root.
    foreach (array_keys($theme->getBaseThemeExtensions()) as $base_name) {
      // A sub-theme of a light-only theme can add its own dark styles.
      if (!empty(self::DARK_MODE_CLASSES[$base_name])) {
        return self::DARK_MODE_CLASSES[$base_name];
      }
    }

    return NULL;
  }

  /**
   * Returns the active content model config, keyed by config name.
   *
   * @return array<string, array<string, mixed>>|\Drupal\Core\StringTranslation\TranslatableMarkup
   *   The keys that Nexus reads from each config object, keyed by config name,
   *   or the message that explains why there is no complete model to draw.
   */
  protected function activeConfig(): array|TranslatableMarkup {
    $keys_by_name = $this->keysByName($this->activeStorage);
    $data_by_name = $keys_by_name === [] ? [] : $this->activeStorage->readMultiple(array_keys($keys_by_name));
    $config = [];
    $name = NULL;

    try {
      // A cached storage leaves a corrupt object out of what it returns.
      foreach ($keys_by_name as $name => $keys) {
        $config[$name] = $this->pickReadable($name, $data_by_name[$name] ?? FALSE, $keys, 'The config object is missing, empty or corrupt.');
      }
    }
    catch (StorageException $exception) {
      $message = 'The content model diagram could not read @name from the active config. ' . Error::DEFAULT_ERROR_MESSAGE;
      Error::logException($this->getLogger('drexus'), $exception, $message, ['@name' => $name], LogLevel::WARNING);

      return $this->t('The config object @name in the active config is empty or could not be read, so there is no complete content model to draw. The site log has the details.', ['@name' => $name]);
    }

    if (!$this->holdsBundle($config)) {
      return $this->t('The site has no content model config.');
    }

    return $config;
  }

  /**
   * Returns the content model config in the sync directory.
   *
   * @return array<string, array<string, mixed>>|\Drupal\Core\StringTranslation\TranslatableMarkup
   *   The keys that Nexus reads from each config object, keyed by config name,
   *   or the message that explains why there is no complete model to draw.
   */
  protected function syncConfig(): array|TranslatableMarkup {
    $config = [];
    $name = NULL;

    try {
      $storage = ($this->syncStorage)();
      $keys_by_name = $this->keysByName($storage);

      // Read 1 object at a time, so the message can name the broken file.
      foreach ($keys_by_name as $name => $keys) {
        $config[$name] = $this->pickReadable($name, $storage->read($name), $keys, 'The file is missing, empty or does not hold a YAML mapping.');
      }
    }
    catch (ConfigDirectoryNotDefinedException) {
      return $this->t("The site has no config sync directory. Set \$settings['config_sync_directory'] in settings.php.");
    }
    // A YAML file that holds only text causes a TypeError in core.
    catch (\Throwable $exception) {
      $message = 'The content model diagram could not read @name from the config sync directory. ' . Error::DEFAULT_ERROR_MESSAGE;
      Error::logException($this->getLogger('drexus'), $exception, $message, ['@name' => $name ?? 'the config list'], LogLevel::WARNING);

      if ($name === NULL) {
        return $this->t('The config sync directory could not be read. The site log has the details.');
      }

      return $this->t('The file @file in the config sync directory is empty or could not be read, so there is no complete content model to draw. The site log has the details.', ['@file' => $name . '.yml']);
    }

    if (!$this->holdsBundle($config)) {
      return $this->t('The config sync directory is missing, cannot be read or has no content model config.');
    }

    return $config;
  }

  /**
   * Checks whether config holds a bundle, which Nexus needs to draw a model.
   *
   * @param array<string, array<string, mixed>> $config
   *   The content model config, keyed by config name.
   */
  protected function holdsBundle(array $config): bool {
    foreach (array_keys($config) as $name) {
      foreach (self::KEYS as $prefix => $keys) {
        if ($keys === self::BUNDLE_KEYS && str_starts_with($name, $prefix)) {
          return TRUE;
        }
      }
    }

    return FALSE;
  }

  /**
   * Returns the keys to read from each content model object in a storage.
   *
   * @return array<string, string[]>
   *   The keys, keyed by config name.
   */
  protected function keysByName(StorageInterface $storage): array {
    $keys_by_name = [];

    foreach (self::KEYS as $prefix => $keys) {
      $keys_by_name += array_fill_keys($storage->listAll($prefix), $keys);
    }

    return $keys_by_name;
  }

  /**
   * Returns the given keys of a config object that the page can hold.
   *
   * @param string $name
   *   The config name.
   * @param mixed $data
   *   What the storage read for the object.
   * @param string[] $keys
   *   The keys to keep.
   * @param string $problem
   *   The error for an object with no data.
   *
   * @return array<string, mixed>
   *   The kept keys and their values.
   *
   * @throws \Drupal\Core\Config\StorageException
   *   When the object has no data, or JSON can't hold the kept values.
   */
  protected function pickReadable(string $name, mixed $data, array $keys, string $problem): array {
    if (!is_array($data) || $data === []) {
      throw new StorageException($problem);
    }

    $picked = $this->pick($data, $keys);
    $error = $this->jsonError(['config' => [$name => $picked]]);

    if ($error !== NULL) {
      throw new StorageException($error);
    }

    return $picked;
  }

  /**
   * Returns a copy of config data that holds only the given keys.
   *
   * @param array<string, mixed> $data
   *   The config data.
   * @param string[] $keys
   *   The keys to keep, with a dot between the levels of a nested key.
   *
   * @return array<string, mixed>
   *   The kept keys and their values. A key that the data lacks stays absent.
   */
  protected function pick(array $data, array $keys): array {
    $picked = [];

    foreach ($keys as $key) {
      $parents = explode('.', $key);
      $exists = FALSE;
      $value = NestedArray::getValue($data, $parents, $exists);

      if ($exists) {
        NestedArray::setValue($picked, $parents, $value);
      }
    }

    return $picked;
  }

}
