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
    $links = self::links($nodes, $edges);
    $visited = [];
    $dropped = [];

    foreach (array_keys($links) as $start) {
      if (isset($visited[$start])) {
        continue;
      }

      $group = self::group($start, $links);
      $visited += $group;

      if (self::isUnrelated($group, $links, $bundles)) {
        $dropped += $group;
      }
    }

    return $dropped;
  }

  /**
   * Returns the ids that each annotation node connects to.
   *
   * @param array<int|string, mixed> $nodes
   *   The annotation nodes.
   * @param array<int|string, mixed> $edges
   *   The annotation edges.
   *
   * @return array<int|string, string[]>
   *   The ids, keyed by the id of the annotation node.
   */
  protected static function links(array $nodes, array $edges): array {
    $links = [];
    $pairs = [];

    foreach ($nodes as $node) {
      $id = self::text($node, 'id');
      $links[$id] = [];
      $pairs[] = [self::text($node, 'attach'), $id];
    }

    foreach ($edges as $edge) {
      $pairs[] = [self::text($edge, 'from'), self::text($edge, 'to')];
    }

    foreach ($pairs as [$from, $to]) {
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

    return $links;
  }

  /**
   * Returns the ids of the annotation nodes in the group of a node.
   *
   * @param int|string $start
   *   The id of the node.
   * @param array<int|string, string[]> $links
   *   The ids that each annotation node connects to.
   *
   * @return array<int|string, true>
   *   The ids, the given one included, as array keys.
   */
  protected static function group(int|string $start, array $links): array {
    $group = [$start => TRUE];
    $queue = [$start];

    while ($queue !== []) {
      $connected = array_fill_keys($links[array_pop($queue)], TRUE);
      $next = array_diff_key(array_intersect_key($connected, $links), $group);
      $group += $next;
      array_push($queue, ...array_keys($next));
    }

    return $group;
  }

  /**
   * Checks whether a group connects to bundles, but to none of the given ones.
   *
   * @param array<int|string, true> $group
   *   The ids of the annotation nodes in the group, as array keys.
   * @param array<int|string, string[]> $links
   *   The ids that each annotation node connects to.
   * @param array<string, true> $bundles
   *   The ids of the given bundles, as array keys.
   */
  protected static function isUnrelated(array $group, array $links, array $bundles): bool {
    $elsewhere = FALSE;

    foreach (array_merge(...array_values(array_intersect_key($links, $group))) as $id) {
      if (isset($links[$id])) {
        continue;
      }

      $bundle_id = self::bundleId($id);

      if (isset($bundles[$bundle_id])) {
        return FALSE;
      }

      // The id of a bundle has a dot. Any other id belongs to no known node.
      $elsewhere = $elsewhere || str_contains($bundle_id, '.');
    }

    return $elsewhere;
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
