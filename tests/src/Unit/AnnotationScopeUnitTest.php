<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\drexus\AnnotationScope;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reducing annotations to a set of bundles.
 */
#[CoversClass(AnnotationScope::class)]
#[Group('drexus')]
class AnnotationScopeUnitTest extends UnitTestCase {

  /**
   * Tests the annotations kept for the 'node.article' bundle.
   *
   * @param array<string, array<int|string, mixed>> $annotations
   *   The annotations.
   * @param array<string, array<int|string, mixed>> $expected
   *   The expected annotations.
   */
  #[DataProvider('dataProviderReduce')]
  public function testReduce(array $annotations, array $expected): void {
    $this->assertSame($expected, AnnotationScope::reduce($annotations, ['node.article']));
  }

  /**
   * Provides data for testing the reduction.
   */
  public static function dataProviderReduce(): array {
    $near = ['id' => 'near', 'attach' => 'node.article'];
    $far = ['id' => 'far', 'attach' => 'node.page'];
    $api = ['id' => 'api', 'kind' => 'api'];
    $log = ['id' => 'log', 'kind' => 'api'];
    $near_api = ['from' => 'near', 'to' => 'api'];
    $far_api = ['from' => 'far', 'to' => 'api'];
    $far_log = ['from' => 'log', 'to' => 'far'];

    return [
      'no annotations' => [[], []],
      'attached to a bundle' => [['nodes' => [$far, $near]], ['nodes' => [$near]]],
      'attached to a field' => [
        ['nodes' => [['id' => 'a', 'attach' => 'field:node.article:title'], ['id' => 'b', 'attach' => 'field:node.page:title']]],
        ['nodes' => [['id' => 'a', 'attach' => 'field:node.article:title']]],
      ],
      'connected to no bundle' => [['nodes' => [$api, $log], 'edges' => [['from' => 'api', 'to' => 'log']]], ['nodes' => [$api, $log], 'edges' => [['from' => 'api', 'to' => 'log']]]],
      'group of another bundle' => [['nodes' => [$near, $api, $far, $log], 'edges' => [$near_api, $far_log]], ['nodes' => [$near, $api], 'edges' => [$near_api]]],
      'group of both bundles' => [['nodes' => [$near, $api, $far], 'edges' => [$near_api, $far_api]], ['nodes' => [$near, $api, $far], 'edges' => [$near_api, $far_api]]],
      'edge to a bundle' => [
        ['nodes' => [$api, $log], 'edges' => [['from' => 'node.article', 'to' => 'api'], ['from' => 'log', 'to' => 'node.page']]],
        ['nodes' => [$api], 'edges' => [['from' => 'node.article', 'to' => 'api']]],
      ],
      'cycle' => [['nodes' => [$far, $api], 'edges' => [$far_api, ['from' => 'api', 'to' => 'far'], ['from' => 'far', 'to' => 'far']]], []],
      'computed fields' => [['computed_fields' => ['node.article' => [['name' => 'x']], 'node.page' => [['name' => 'y']]]], ['computed_fields' => ['node.article' => [['name' => 'x']]]]],
      'numeric ids' => [['nodes' => [['id' => 1, 'attach' => 'node.page'], ['id' => 2]], 'edges' => [['from' => 1, 'to' => 2]]], []],
      'edge between bundles' => [
        ['edges' => [['from' => 'node.page', 'to' => 'node.event'], ['from' => 'node.page', 'to' => 'field:node.article:title']]],
        ['edges' => [['from' => 'node.page', 'to' => 'field:node.article:title']]],
      ],
      'unknown id' => [['nodes' => [['id' => 'note', 'attach' => 'missing']]], ['nodes' => [['id' => 'note', 'attach' => 'missing']]]],
      'malformed nodes stay' => [['nodes' => ['broken', ['label' => 'No id'], ['id' => ['x']]], 'edges' => [NULL, ['from' => 'api']]], ['nodes' => ['broken', ['label' => 'No id'], ['id' => ['x']]]]],
      'malformed field id' => [['nodes' => [['id' => 'a', 'attach' => 'field:']]], ['nodes' => [['id' => 'a', 'attach' => 'field:']]]],
    ];
  }

}
