<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\Core\KeyValueStore\KeyValueMemoryFactory;
use Drupal\drexus\DiagramLayout;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the saved layout of the diagram.
 */
#[CoversClass(DiagramLayout::class)]
#[Group('drexus')]
class DiagramLayoutUnitTest extends UnitTestCase {

  /**
   * Tests reading a layout from JSON.
   *
   * @param string $json
   *   The JSON.
   * @param array<int|string, array<string, int>>|null $expected
   *   The expected layout, or NULL when the JSON is rejected.
   */
  #[DataProvider('dataProviderParse')]
  public function testParse(string $json, ?array $expected): void {
    $this->assertSame($expected, DiagramLayout::parse($json));
  }

  /**
   * Provides data for testing the JSON of a layout.
   */
  public static function dataProviderParse(): array {
    $valid = '"node.page":{"x":1,"y":2}';
    $long = str_repeat('a', 1024);

    return [
      'entity, field and reference' => [
        '{"node.article":{"x":0,"y":-5},"field:node.article:field_tags":{"x":200,"y":0},"proxy:field:node.article:field_tags>taxonomy_term.tags":{"x":300,"y":0}}',
        [
          'node.article' => ['x' => 0, 'y' => -5],
          'field:node.article:field_tags' => ['x' => 200, 'y' => 0],
          'proxy:field:node.article:field_tags>taxonomy_term.tags' => ['x' => 300, 'y' => 0],
        ],
      ],
      'decimal' => ['{"node.article":{"x":1.6,"y":-1.6}}', ['node.article' => ['x' => 2, 'y' => -2]]],
      'numeric id' => ['{"0":{"x":1,"y":2}}', [0 => ['x' => 1, 'y' => 2]]],
      'other keys of a position are dropped' => ['{"node.article":{"x":1,"y":2,"z":"<b>"}}', ['node.article' => ['x' => 1, 'y' => 2]]],
      'furthest position' => ['{"node.article":{"x":1000000000,"y":-1000000000}}', ['node.article' => ['x' => 1000000000, 'y' => -1000000000]]],
      'longest id' => [sprintf('{"%s":{"x":1,"y":2}}', $long), [$long => ['x' => 1, 'y' => 2]]],
      'empty text' => ['', NULL],
      'malformed JSON' => ['{"node.article":', NULL],
      'null' => ['null', NULL],
      'number' => ['1', NULL],
      'list' => ['[{"x":1,"y":2}]', NULL],
      'no positions' => ['{}', NULL],
      'empty id' => ['{"":{"x":1,"y":2}}', NULL],
      'id over the limit' => [sprintf('{"%sa":{"x":1,"y":2}}', $long), NULL],
      'invalid UTF-8' => ["{\"node.\xC3\":{\"x\":1,\"y\":2}}", NULL],
      'missing coordinate' => ['{' . $valid . ',"node.article":{"x":1}}', NULL],
      'text coordinate' => ['{' . $valid . ',"node.article":{"x":"1","y":2}}', NULL],
      'null coordinate' => ['{' . $valid . ',"node.article":{"x":null,"y":2}}', NULL],
      'nested coordinate' => ['{' . $valid . ',"node.article":{"x":{"a":1},"y":2}}', NULL],
      'position over the limit' => ['{' . $valid . ',"node.article":{"x":1000000001,"y":2}}', NULL],
      'infinite position' => ['{' . $valid . ',"node.article":{"x":1e999,"y":2}}', NULL],
      'position that is a list' => ['{' . $valid . ',"node.article":[1,2]}', NULL],
      'position that is text' => ['{' . $valid . ',"node.article":"1,2"}', NULL],
      'over the size limit' => ['{' . $valid . str_repeat(' ', DiagramLayout::MAX_LENGTH) . '}', NULL],
    ];
  }

  /**
   * Tests saving, replacing and resetting the layout.
   */
  public function testStorage(): void {
    $factory = new KeyValueMemoryFactory();
    $layout = new DiagramLayout($factory);

    $this->assertSame([], $layout->load());

    $layout->save(['node.article' => ['x' => 1, 'y' => 2], 'node.page' => ['x' => 3, 'y' => 4]]);
    $layout->save(['node.article' => ['x' => 5, 'y' => 6]]);
    $this->assertSame(['node.article' => ['x' => 5, 'y' => 6]], (new DiagramLayout($factory))->load());

    $layout->reset();
    $this->assertSame([], $layout->load());

    $factory->get(DiagramLayout::COLLECTION)->set('layout', 'broken');
    $this->assertSame([], $layout->load());
  }

}
