<?php

declare(strict_types=1);

namespace Drupal\drexus;

/**
 * Reduces annotations to the ones that concern a set of bundles.
 */
class AnnotationScope {

  /**
   * Returns the annotations that concern the given bundles.
   *
   * Annotation nodes that connect to each other form a group. A group that
   * connects to bundles, but to none of the given ones, is left out with its
   * edges. A group that connects to no bundle stays. An edge stays when it
   * connects to a node that stays or to a given bundle.
   *
   * @param array<string, array<int|string, mixed>> $annotations
   *   The 'nodes', 'edges' and 'computed_fields' of the annotations.
   * @param string[] $ids
   *   The ids of the bundles, such as 'node.article'.
   *
   * @return array<string, array<int|string, mixed>>
   *   The annotations, without the keys that hold no item.
   */
  public static function reduce(array $annotations, array $ids): array {
    $nodes = $annotations['nodes'] ?? [];
    $edges = $annotations['edges'] ?? [];
    $bundles = array_fill_keys($ids, TRUE);
    $dropped = self::unrelated($nodes, $edges, $bundles);
    $nodes = array_values(array_filter($nodes, static fn(mixed $node): bool => !isset($dropped[self::text($node, 'id')])));
    $kept = array_fill_keys(array_map(static fn(mixed $node): string => self::text($node, 'id'), $nodes), TRUE);
    $concerns = static fn(string $id): bool => $id !== '' && (isset($kept[$id]) || isset($bundles[self::bundleId($id)]));

    return array_filter([
      'nodes' => $nodes,
      'edges' => array_values(array_filter($edges, static fn(mixed $edge): bool => $concerns(self::text($edge, 'from')) || $concerns(self::text($edge, 'to')))),
      'computed_fields' => array_intersect_key($annotations['computed_fields'] ?? [], $bundles),
    ]);
  }

  /**
   * Returns the ids of the nodes in groups that concern other bundles only.
   *
   * @param array<int|string, mixed> $nodes
   *   The annotation nodes.
   * @param array<int|string, mixed> $edges
   *   The annotation edges.
   * @param array<string, true> $bundles
   *   The ids of the bundles to keep annotations of, as array keys.
   *
   * @return array<int|string, true>
   *   The ids, as array keys.
   */
  protected static function unrelated(array $nodes, array $edges, array $bundles): array {
    $links = [];

    foreach ($nodes as $node) {
      $links[self::text($node, 'id')] = [];
    }

    foreach ([[$nodes, 'attach', 'id'], [$edges, 'from', 'to']] as [$items, $from_key, $to_key]) {
      foreach ($items as $item) {
        $from = self::text($item, $from_key);
        $to = self::text($item, $to_key);

        if ($from === '' || $to === '') {
          continue;
        }

        if (isset($links[$from])) {
          $links[$from][] = $to;
        }

        if (isset($links[$to])) {
          $links[$to][] = $from;
        }
      }
    }

    $visited = [];
    $dropped = [];

    foreach (array_keys($links) as $start) {
      if (isset($visited[$start])) {
        continue;
      }

      $group = [$start => TRUE];
      $queue = [$start];
      $elsewhere = FALSE;
      $related = FALSE;

      while ($queue !== []) {
        foreach ($links[array_pop($queue)] as $id) {
          if (isset($group[$id])) {
            continue;
          }

          if (isset($links[$id])) {
            $group[$id] = TRUE;
            $queue[] = $id;
          }
          elseif (isset($bundles[self::bundleId($id)])) {
            $related = TRUE;
          }
          // The id of a bundle has a dot. Any other id is of no known node.
          elseif (str_contains(self::bundleId($id), '.')) {
            $elsewhere = TRUE;
          }
        }
      }

      $visited += $group;

      if ($elsewhere && !$related) {
        $dropped += $group;
      }
    }

    return $dropped;
  }

  /**
   * Returns the bundle id in the id of a bundle or a field.
   *
   * @param string $id
   *   The id, such as 'node.article' or 'field:node.article:field_tags'.
   */
  protected static function bundleId(string $id): string {
    return str_starts_with($id, 'field:') ? explode(':', $id)[1] : $id;
  }

  /**
   * Returns a value of an item as text, or an empty string for any other value.
   */
  protected static function text(mixed $item, string $key): string {
    $value = is_array($item) ? $item[$key] ?? '' : '';

    return is_scalar($value) ? (string) $value : '';
  }

}
