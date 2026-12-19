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
    $article = ['type' => 'article', 'name' => 'Article'];
    $tags = ['vid' => 'tags', 'name' => 'Tags'];
    $image = ['id' => 'image', 'label' => 'Image'];
    $section = ['id' => 'section', 'label' => 'Section'];
    $basic = ['id' => 'basic', 'label' => 'Basic block'];
    $storage = ['id' => 'node.field_tags', 'type' => 'entity_reference'];
    $field = ['id' => 'node.article.field_tags', 'field_type' => 'entity_reference'];

    return [
      'empty storage' => [[], []],
      'unrelated config only' => [['system.site' => ['name' => 'My site'], 'node.settings' => []], []],
      'content types only' => [['node.type.article' => $article], ['node.type.article' => $article]],
      'every prefix' => [
        [
          'field.field.node.article.field_tags' => $field,
          'node.type.article' => $article,
          'system.site' => ['name' => 'My site'],
          'taxonomy.vocabulary.tags' => $tags,
          'media.type.image' => $image,
          'paragraphs.paragraphs_type.section' => $section,
          'block_content.type.basic' => $basic,
          'field.storage.node.field_tags' => $storage,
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
    ];
  }

}
