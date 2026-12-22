<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\Core\Config\StorageInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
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

    $container = new ContainerBuilder();
    $container->set('config.factory', $this->getConfigFactoryStub(['system.site' => ['name' => 'My site']]));
    \Drupal::setContainer($container);

    $build = (new DiagramController($storage))->diagram();

    $this->assertSame('html_tag', $build['#type']);
    $this->assertSame('div', $build['#tag']);
    $this->assertSame(['class' => ['drexus-diagram'], 'data-drexus-diagram' => TRUE], $build['#attributes']);
    $this->assertSame(['drexus/diagram'], $build['#attached']['library']);
    $this->assertSame(['config' => $expected_config, 'title' => 'My site'], $build['#attached']['drupalSettings']['drexus']);
    $this->assertSame(0, $build['#cache']['max-age']);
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
