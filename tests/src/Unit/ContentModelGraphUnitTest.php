<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\drexus\ContentModelGraph;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the graph of a content model.
 */
#[CoversClass(ContentModelGraph::class)]
#[Group('drexus')]
class ContentModelGraphUnitTest extends UnitTestCase {

  /**
   * Tests which bundles are in reach of a bundle.
   *
   * @param array<string, array<string, mixed>> $config
   *   The content model config, keyed by config name.
   * @param string $id
   *   The id of the first bundle.
   * @param int $depth
   *   The depth.
   * @param string[] $expected
   *   The ids of the expected bundles, in any order.
   */
  #[DataProvider('dataProviderReach')]
  public function testReach(array $config, string $id, int $depth, array $expected): void {
    $ids = (new ContentModelGraph($config))->reach($id, $depth);

    $this->assertSame($id, $ids[0]);
    $this->assertEqualsCanonicalizing($expected, $ids);
  }

  /**
   * Provides data for testing the bundles in reach.
   */
  public static function dataProviderReach(): array {
    $bundles = array_fill_keys(['node.type.a', 'node.type.b', 'node.type.c', 'node.type.d', 'taxonomy.vocabulary.tags', 'paragraphs.paragraphs_type.text', 'paragraphs.paragraphs_type.quote'], ['name' => 'Name']);
    $chain = $bundles + self::reference('node.a', 'next', 'node', ['b']) + self::reference('node.b', 'next', 'node', ['c']) + self::reference('node.c', 'next', 'node', ['d']);
    $cycle = $bundles + self::reference('node.a', 'next', 'node', ['b']) + self::reference('node.b', 'next', 'node', ['c']) + self::reference('node.c', 'next', 'node', ['a']);
    $any = $bundles + self::reference('node.a', 'topic', 'taxonomy_term', NULL) + self::reference('node.b', 'topic', 'taxonomy_term', []) + self::reference('node.c', 'topic', 'taxonomy_term', ['tags']);
    $negated = $bundles + self::reference('node.a', 'parts', 'paragraph', ['quote'], 1) + self::reference('node.b', 'parts', 'paragraph', ['quote', 'text'], TRUE) + self::reference('node.c', 'parts', 'paragraph', NULL, '1') + self::reference('node.d', 'parts', 'paragraph', ['quote'], 0);

    return [
      'no reference' => [$bundles, 'node.a', 3, ['node.a']],
      'depth 0' => [$chain, 'node.a', 0, ['node.a']],
      'outgoing, depth 1' => [$chain, 'node.a', 1, ['node.a', 'node.b']],
      'outgoing, depth 2' => [$chain, 'node.a', 2, ['node.a', 'node.b', 'node.c']],
      'both directions' => [$chain, 'node.b', 1, ['node.a', 'node.b', 'node.c']],
      'incoming only' => [$chain, 'node.d', 2, ['node.b', 'node.c', 'node.d']],
      'cycle, depth 1' => [$cycle, 'node.a', 1, ['node.a', 'node.b', 'node.c']],
      'cycle, depth past its length' => [$cycle, 'node.a', 50, ['node.a', 'node.b', 'node.c']],
      'reference to itself' => [$bundles + self::reference('node.a', 'related', 'node', ['a']), 'node.a', 3, ['node.a']],
      'references to each other' => [$bundles + self::reference('node.a', 'x', 'node', ['b']) + self::reference('node.b', 'y', 'node', ['a']), 'node.a', 3, ['node.a', 'node.b']],
      'any target is not followed' => [$any, 'node.a', 3, ['node.a']],
      'any target with an empty list is not followed' => [$any, 'node.b', 3, ['node.b']],
      'any target is not followed back' => [$any, 'taxonomy_term.tags', 3, ['taxonomy_term.tags', 'node.c']],
      'negated list' => [$negated, 'node.a', 1, ['node.a', 'paragraph.text']],
      'negated list of every bundle' => [$negated, 'node.b', 3, ['node.b']],
      'negated empty list' => [$negated, 'node.c', 1, ['node.c', 'paragraph.text', 'paragraph.quote']],
      'list that is not negated' => [$negated, 'node.d', 1, ['node.d', 'paragraph.quote']],
      'negated lists followed back' => [$negated, 'paragraph.text', 1, ['paragraph.text', 'node.a', 'node.c']],
      'revisions reference' => [$bundles + self::reference('node.a', 'parts', 'paragraph', ['text'], NULL, 'entity_reference_revisions'), 'node.a', 1, ['node.a', 'paragraph.text']],
      'other field type with a target type' => [$bundles + self::reference('node.a', 'file', 'node', ['b'], NULL, 'file'), 'node.a', 1, ['node.a']],
      'user as a source' => [$bundles + self::reference('user.user', 'page', 'node', ['a']), 'node.a', 1, ['node.a', 'user.user']],
      'entity type that Nexus does not draw' => [$bundles + self::reference('comment.comment', 'page', 'node', ['a']), 'node.a', 1, ['node.a']],
      'target with no config joins its sources' => [$bundles + self::reference('node.a', 'x', 'product', ['shirt']) + self::reference('node.b', 'x', 'product', ['shirt']), 'node.a', 2, ['node.a', 'product.shirt', 'node.b']],
      'field with no storage' => [array_diff_key($chain, ['field.storage.node.next' => TRUE]), 'node.a', 3, ['node.a']],
      'numeric bundle' => [$bundles + ['node.type.1' => ['name' => 'One']] + self::reference('node.a', 'x', 'node', ['1']), 'node.a', 1, ['node.a', 'node.1']],
    ];
  }

  /**
   * Tests that a field without a type gets the type of its storage.
   */
  public function testStorageType(): void {
    $config = self::reference('node.a', 'next', 'node', ['b']);
    unset($config['field.field.node.a.next']['field_type']);

    $this->assertSame(['node.a', 'node.b'], (new ContentModelGraph($config))->reach('node.a', 1));
  }

  /**
   * Tests config with values that are not of the expected type.
   */
  public function testMalformedConfig(): void {
    $config = [
      'field.storage.node.x' => ['entity_type' => 'node', 'field_name' => 'x', 'type' => 'entity_reference', 'settings' => 'broken'],
      'field.field.node.a.x' => ['entity_type' => 'node', 'bundle' => 'a', 'field_name' => 'x', 'field_type' => 'entity_reference'],
      'field.field.node.b.x' => ['entity_type' => ['node'], 'bundle' => 'b'],
      'field.field.node.c.x' => ['entity_type' => 'node'],
    ];
    $graph = new ContentModelGraph($config);

    $this->assertSame(['node.a'], $graph->reach('node.a', 3));
    $this->assertEqualsCanonicalizing(['field.field.node.a.x', 'field.storage.node.x'], array_keys($graph->configOf(['node.a', 'node.b', 'node.'])));
  }

  /**
   * Tests that the config holds only the given bundles and their fields.
   */
  public function testConfigOf(): void {
    $config = [
      'node.type.a' => ['name' => 'A'],
      'node.type.ab' => ['name' => 'AB'],
      'taxonomy.vocabulary.tags' => ['name' => 'Tags'],
    ] + self::reference('node.a', 'topic', 'taxonomy_term', ['tags']) + self::reference('node.ab', 'topic', 'taxonomy_term', ['tags']) + self::reference('node.ab', 'other', 'node', ['a']);
    $graph = new ContentModelGraph($config);

    $names = ['node.type.a', 'taxonomy.vocabulary.tags', 'field.storage.node.topic', 'field.field.node.a.topic'];
    $this->assertEquals(array_intersect_key($config, array_flip($names)), $graph->configOf(['node.a', 'taxonomy_term.tags', 'product.shirt']));

    // Nexus would draw a field with an emptied list to "Any".
    $without_target = $graph->configOf(['node.a']);
    $this->assertArrayNotHasKey('taxonomy.vocabulary.tags', $without_target);
    $this->assertSame($config['field.field.node.a.topic'], $without_target['field.field.node.a.topic']);
  }

  /**
   * Tests that a negated list is resolved from the whole model.
   */
  public function testConfigOfNegatedList(): void {
    $config = array_fill_keys(['node.type.a', 'node.type.b', 'paragraphs.paragraphs_type.quote', 'paragraphs.paragraphs_type.text', 'paragraphs.paragraphs_type.video'], ['name' => 'Name'])
      + self::reference('node.a', 'parts', 'paragraph', ['quote'], 1)
      + self::reference('node.b', 'parts', 'paragraph', ['quote', 'text', 'video'], 1);

    $filtered = (new ContentModelGraph($config))->configOf(['node.a', 'node.b', 'paragraph.text']);

    $this->assertSame(['target_bundles' => ['text' => 'text', 'video' => 'video'], 'negate' => FALSE], $filtered['field.field.node.a.parts']['settings']['handler_settings']);
    $this->assertSame(['target_bundles' => [], 'negate' => FALSE], $filtered['field.field.node.b.parts']['settings']['handler_settings']);
    $this->assertArrayNotHasKey('paragraphs.paragraphs_type.video', $filtered);
  }

  /**
   * Returns the config of a reference field and its storage.
   *
   * @param string $source
   *   The id of the bundle that has the field.
   * @param string $field_name
   *   The field name.
   * @param string $target_type
   *   The entity type that the field references.
   * @param string[]|null $target_bundles
   *   The listed bundles.
   * @param mixed $negate
   *   The value of the setting that negates the list, or NULL for no setting.
   * @param string $type
   *   The field type.
   *
   * @return array<string, array<string, mixed>>
   *   The config, keyed by config name.
   */
  protected static function reference(string $source, string $field_name, string $target_type, ?array $target_bundles, mixed $negate = NULL, string $type = 'entity_reference'): array {
    [$entity_type, $bundle] = explode('.', $source);
    $handler_settings = ['target_bundles' => $target_bundles === NULL ? NULL : array_combine($target_bundles, $target_bundles)];

    if ($negate !== NULL) {
      $handler_settings['negate'] = $negate;
    }

    return [
      sprintf('field.storage.%s.%s', $entity_type, $field_name) => ['entity_type' => $entity_type, 'field_name' => $field_name, 'type' => $type, 'settings' => ['target_type' => $target_type]],
      sprintf('field.field.%s.%s.%s', $entity_type, $bundle, $field_name) => ['entity_type' => $entity_type, 'bundle' => $bundle, 'field_name' => $field_name, 'field_type' => $type, 'settings' => ['handler_settings' => $handler_settings]],
    ];
  }

}
