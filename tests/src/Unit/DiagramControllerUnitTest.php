<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\Core\Config\StorageInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\drexus\Controller\DiagramController;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the content model diagram controller.
 */
#[CoversClass(DiagramController::class)]
#[Group('drexus')]
class DiagramControllerUnitTest extends UnitTestCase {

  /**
   * Tests the render array and the config it hands to Nexus.
   *
   * @param array<string, array<string, mixed>> $storage_data
   *   The config in the active storage, keyed by config name.
   * @param array<string, array<string, mixed>> $expected_config
   *   The config expected in drupalSettings.
   */
  #[DataProvider('dataProviderDiagram')]
  public function testDiagram(array $storage_data, array $expected_config): void {
    $storage = $this->createMock(StorageInterface::class);
    $storage->method('listAll')->willReturnCallback(fn(string $prefix): array => array_values(array_filter(array_keys($storage_data), fn(string $name): bool => str_starts_with($name, $prefix))));
    $storage->method('readMultiple')->willReturnCallback(function (array $names) use ($storage_data): array {
      $this->assertNotEmpty($names, 'The storage is never asked for an empty list of names.');

      return array_intersect_key($storage_data, array_flip($names));
    });

    $this->setUpContainer();

    $build = (new DiagramController($storage, $this->mockThemeManager('stark')))->diagram();

    $this->assertSame('html_tag', $build['#type']);
    $this->assertSame('div', $build['#tag']);
    $this->assertSame(['class' => ['drexus-diagram'], 'data-drexus-diagram' => TRUE], $build['#attributes']);
    $this->assertSame(['drexus/diagram'], $build['#attached']['library']);
    $this->assertSame(['config' => $expected_config, 'title' => 'My site'], $build['#attached']['drupalSettings']['drexus']);
    $this->assertSame(0, $build['#cache']['max-age']);
  }

  /**
   * Tests the dark mode classes sent for the theme that renders the page.
   *
   * @param string $theme
   *   The machine name of the active theme.
   * @param string[] $base_themes
   *   The base themes of the active theme, from the nearest parent.
   * @param string[]|null $expected
   *   The expected classes, or NULL when the setting is absent.
   */
  #[DataProvider('dataProviderDarkModeClasses')]
  public function testDarkModeClasses(string $theme, array $base_themes, ?array $expected): void {
    $storage = $this->createMock(StorageInterface::class);
    $storage->method('listAll')->willReturn([]);

    $this->setUpContainer();

    $build = (new DiagramController($storage, $this->mockThemeManager($theme, $base_themes)))->diagram();
    $settings = $build['#attached']['drupalSettings']['drexus'];

    $this->assertSame($expected !== NULL, array_key_exists('darkModeClasses', $settings));
    $this->assertSame($expected, $settings['darkModeClasses'] ?? NULL);
  }

  /**
   * Provides data for testing the dark mode classes.
   */
  public static function dataProviderDarkModeClasses(): array {
    return [
      'Claro' => ['claro', [], []],
      'Default Admin' => ['default_admin', [], ['dark-mode', 'gin--dark-mode']],
      'Gin on Claro' => ['gin', ['claro'], ['gin--dark-mode']],
      'standalone Gin' => ['gin', [], ['gin--dark-mode']],
      'sub-theme of Gin' => ['my_admin', ['gin', 'claro'], ['gin--dark-mode']],
      'sub-theme of Default Admin' => ['my_admin', ['default_admin'], ['dark-mode', 'gin--dark-mode']],
      'nearest base theme wins' => ['my_admin', ['gin', 'default_admin'], ['gin--dark-mode']],
      'sub-theme of Claro' => ['my_admin', ['claro'], NULL],
      'unsupported theme' => ['stark', [], NULL],
      'unsupported theme with an unsupported base' => ['my_theme', ['stable9'], NULL],
    ];
  }

  /**
   * Tests the annotations sent for what the alter hook leaves in the array.
   *
   * @param mixed $altered
   *   The annotations after the alter hook.
   * @param array<string, mixed>|null $expected
   *   The expected annotations, or NULL when the setting is absent.
   */
  #[DataProvider('dataProviderAnnotations')]
  public function testAnnotations(mixed $altered, ?array $expected): void {
    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->expects($this->never())->method('get');

    $settings = $this->alteredSettings($altered, $logger_factory);

    $this->assertSame($expected !== NULL, array_key_exists('annotations', $settings));
    $this->assertSame($expected, $settings['annotations'] ?? NULL);
  }

  /**
   * Tests that annotations that JSON can't hold are left out and logged.
   *
   * @param mixed $label
   *   The label of an annotation.
   * @param string $error
   *   The expected JSON error.
   */
  #[DataProvider('dataProviderUnencodableAnnotations')]
  public function testUnencodableAnnotations(mixed $label, string $error): void {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger->expects($this->once())->method('warning')->with($this->stringContains('cannot be encoded as JSON'), ['@error' => $error]);

    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->expects($this->once())->method('get')->with('drexus')->willReturn($logger);

    $settings = $this->alteredSettings(['nodes' => [['id' => 'valid'], ['id' => 'broken', 'label' => $label]]], $logger_factory);

    $this->assertSame(['config' => [], 'title' => 'My site'], $settings);
  }

  /**
   * Provides data for testing the annotations that JSON can't hold.
   */
  public static function dataProviderUnencodableAnnotations(): array {
    // The label is the 6th level of drupalSettings, so an array of 508 levels
    // ends 1 level over the limit of 512.
    $deep = [];

    for ($level = 1; $level < 508; $level++) {
      $deep = [$deep];
    }

    return [
      'invalid UTF-8' => [substr('Café', 0, 4), 'Malformed UTF-8 characters, possibly incorrectly encoded'],
      'not a number' => [NAN, 'Inf and NaN cannot be JSON encoded'],
      'infinity' => [INF, 'Inf and NaN cannot be JSON encoded'],
      'nested too deep' => [$deep, 'Maximum stack depth exceeded'],
    ];
  }

  /**
   * Returns the page settings for what the alter hook leaves in the array.
   *
   * @param mixed $altered
   *   The annotations after the alter hook.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   *
   * @return array<string, mixed>
   *   The settings.
   */
  protected function alteredSettings(mixed $altered, LoggerChannelFactoryInterface $logger_factory): array {
    $storage = $this->createMock(StorageInterface::class);
    $storage->method('listAll')->willReturn([]);

    $module_handler = $this->createMock(ModuleHandlerInterface::class);
    $module_handler->expects($this->once())->method('alter')->willReturnCallback(function (string $type, mixed &$data) use ($altered): void {
      $this->assertSame('drexus_annotations', $type);
      $this->assertSame(['nodes' => [], 'edges' => [], 'computed_fields' => []], $data);
      $data = $altered;
    });

    $this->setUpContainer($module_handler);

    $controller = new DiagramController($storage, $this->mockThemeManager('stark'));
    $controller->setLoggerFactory($logger_factory);

    return $controller->diagram()['#attached']['drupalSettings']['drexus'];
  }

  /**
   * Provides data for testing the annotations.
   */
  public static function dataProviderAnnotations(): array {
    $api = ['id' => 'api', 'kind' => 'api'];
    $event = ['id' => 'event', 'kind' => 'event'];
    $edge = ['from' => 'event', 'to' => 'api'];
    $field = ['name' => 'duration'];

    return [
      'unchanged' => [['nodes' => [], 'edges' => [], 'computed_fields' => []], NULL],
      'emptied' => [[], NULL],
      'replaced with an object' => [new \stdClass(), NULL],
      'replaced with a string' => ['broken', NULL],
      'replaced with NULL' => [NULL, NULL],
      'every key' => [
        ['nodes' => [$api], 'edges' => [$edge], 'computed_fields' => ['node.article' => [$field]]],
        ['nodes' => [$api], 'edges' => [$edge], 'computed_fields' => ['node.article' => [$field]]],
      ],
      'empty keys are left out' => [['nodes' => [$api], 'edges' => [], 'computed_fields' => ['node.article' => []]], ['nodes' => [$api]]],
      'title and unknown keys are left out' => [['title' => 'Overlay', 'other' => ['a'], 'nodes' => [$api]], ['nodes' => [$api]]],
      'only a title' => [['title' => 'Overlay'], NULL],
      'lists with gaps and string keys' => [
        ['nodes' => [1 => $api, 'event' => $event], 'edges' => [3 => $edge], 'computed_fields' => ['node.article' => [2 => $field]]],
        ['nodes' => [$api, $event], 'edges' => [$edge], 'computed_fields' => ['node.article' => [$field]]],
      ],
      'values that are not lists' => [['nodes' => 'broken', 'edges' => NULL, 'computed_fields' => 'broken'], NULL],
      'computed fields that are not a list' => [['computed_fields' => ['node.article' => 'broken', 'node.page' => [$field]]], ['computed_fields' => ['node.page' => [$field]]]],
    ];
  }

  /**
   * Sets a container with the services that the base controller looks up.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface|null $module_handler
   *   The module handler, or NULL for one with no hook implementations.
   */
  protected function setUpContainer(?ModuleHandlerInterface $module_handler = NULL): void {
    $container = new ContainerBuilder();
    $container->set('config.factory', $this->getConfigFactoryStub(['system.site' => ['name' => 'My site']]));
    $container->set('module_handler', $module_handler ?? $this->createMock(ModuleHandlerInterface::class));
    \Drupal::setContainer($container);
  }

  /**
   * Returns a theme manager whose active theme has the given name and bases.
   *
   * @param string $name
   *   The machine name of the active theme.
   * @param string[] $base_themes
   *   The base themes of the active theme, from the nearest parent.
   */
  protected function mockThemeManager(string $name, array $base_themes = []): ThemeManagerInterface {
    $extensions = array_fill_keys($base_themes, $this->createMock(Extension::class));

    $theme_manager = $this->createMock(ThemeManagerInterface::class);
    $theme_manager->method('getActiveTheme')->willReturn(new ActiveTheme(['name' => $name, 'base_theme_extensions' => $extensions]));

    return $theme_manager;
  }

  /**
   * Provides data for testing the render array.
   */
  public static function dataProviderDiagram(): array {
    $unread = [
      'uuid' => '6f1c1f0e-2b0a-4c43-9d58-0f4a1a6a9b21',
      'dependencies' => ['module' => ['node']],
      'third_party_settings' => ['menu_ui' => ['parent' => 'main:']],
      '_core' => ['default_config_hash' => 'hash'],
    ];

    $article = ['name' => 'Article', 'description' => 'News.'];
    $tags = ['name' => 'Tags'];
    $image = ['label' => 'Image'];
    $section = ['label' => 'Section'];
    $basic = ['label' => 'Basic block'];
    $storage = [
      'entity_type' => 'node',
      'field_name' => 'field_tags',
      'type' => 'entity_reference',
      'cardinality' => -1,
      'settings' => [
        'target_type' => 'taxonomy_term',
        'allowed_values' => [['value' => 'a', 'label' => 'A']],
        'allowed_values_function' => 'example_allowed_values',
      ],
    ];
    $field = [
      'entity_type' => 'node',
      'bundle' => 'article',
      'field_name' => 'field_tags',
      'field_type' => 'entity_reference',
      'label' => 'Tags',
      'description' => 'Pick tags.',
      'required' => TRUE,
      'translatable' => FALSE,
      'default_value' => [['target_uuid' => 'a1b2']],
      'settings' => ['handler_settings' => ['target_bundles' => ['tags' => 'tags'], 'negate' => 0]],
    ];

    return [
      'empty storage' => [[], []],
      'unrelated config only' => [['system.site' => ['name' => 'My site'], 'node.settings' => []], []],
      'content types only' => [['node.type.article' => $article], ['node.type.article' => $article]],
      'every prefix, with keys that Nexus does not read' => [
        [
          'field.field.node.article.field_tags' => array_replace_recursive($field, $unread, [
            'id' => 'node.article.field_tags',
            'settings' => ['handler' => 'default', 'handler_settings' => ['sort' => ['field' => 'name']]],
          ]),
          'node.type.article' => $article + $unread + ['type' => 'article'],
          'system.site' => ['name' => 'My site'],
          'taxonomy.vocabulary.tags' => $tags + $unread + ['vid' => 'tags'],
          'media.type.image' => $image + $unread + ['source' => 'image'],
          'paragraphs.paragraphs_type.section' => $section + $unread + ['behavior_plugins' => []],
          'block_content.type.basic' => $basic + $unread + ['revision' => 0],
          'field.storage.node.field_tags' => array_replace_recursive($storage, $unread, ['module' => 'core', 'settings' => ['max_length' => 255]]),
        ],
        [
          'node.type.article' => $article,
          'taxonomy.vocabulary.tags' => $tags,
          'media.type.image' => $image,
          'paragraphs.paragraphs_type.section' => $section,
          'block_content.type.basic' => $basic,
          'field.storage.node.field_tags' => $storage,
          'field.field.node.article.field_tags' => $field,
        ],
      ],
      'missing nested keys stay absent' => [
        ['field.field.node.article.field_body' => ['label' => 'Body', 'settings' => []]],
        ['field.field.node.article.field_body' => ['label' => 'Body']],
      ],
      'settings that are not an array' => [
        ['field.storage.node.field_body' => ['type' => 'string', 'settings' => 'broken']],
        ['field.storage.node.field_body' => ['type' => 'string']],
      ],
      'empty values are kept' => [
        ['field.field.node.article.field_body' => ['default_value' => [], 'description' => '', 'required' => FALSE, 'translatable' => NULL]],
        ['field.field.node.article.field_body' => ['description' => '', 'required' => FALSE, 'translatable' => NULL, 'default_value' => []]],
      ],
    ];
  }

}
