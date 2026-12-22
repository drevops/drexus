<?php

declare(strict_types=1);

namespace Drupal\drexus\Controller;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Theme\ThemeManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Draws the site's content model with Nexus.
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
   * its sub-themes. Default Admin uses a different class in early Drupal 11.4
   * releases.
   */
  protected const DARK_MODE_CLASSES = [
    'claro' => [],
    'default_admin' => ['dark-mode', 'gin--dark-mode'],
    'gin' => ['gin--dark-mode'],
  ];

  public function __construct(
    #[Autowire(service: 'config.storage')]
    protected StorageInterface $activeStorage,
    #[Autowire(service: 'theme.manager')]
    protected ThemeManagerInterface $themeManager,
  ) {}

  /**
   * Renders the element that Nexus mounts into, with the model config.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function diagram(): array {
    $settings = [
      'config' => $this->modelConfig(),
      'title' => $this->config('system.site')->get('name'),
    ];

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
      // Adding a bundle or a field changes the config list, which no cache
      // tag covers.
      '#cache' => [
        'max-age' => 0,
      ],
    ];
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
   * @return array<string, array<string, mixed>>
   *   The keys that Nexus reads from each config object, keyed by config name.
   */
  protected function modelConfig(): array {
    $config = [];

    foreach (self::KEYS as $prefix => $keys) {
      $names = $this->activeStorage->listAll($prefix);

      if ($names === []) {
        continue;
      }

      foreach ($this->activeStorage->readMultiple($names) as $name => $data) {
        $config[$name] = $this->pick($data, $keys);
      }
    }

    return $config;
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
