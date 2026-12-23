<?php

declare(strict_types=1);

namespace Drupal\drexus;

use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;

/**
 * Stores where the diagram draws each bundle and field.
 *
 * The state service loads its values on every request, and a layout can take
 * hundreds of kilobytes, so the layout has a key-value collection of its own.
 */
class DiagramLayout {

  /**
   * The key-value collection of the module.
   */
  public const COLLECTION = 'drexus';

  /**
   * The key of the layout in the collection.
   */
  protected const KEY = 'layout';

  /**
   * The longest layout that is accepted, in bytes of JSON.
   */
  public const MAX_LENGTH = 2 * 1024 * 1024;

  /**
   * The longest id of a node, in bytes.
   *
   * The id of a reference holds the ids of its field and its target.
   */
  protected const MAX_ID_LENGTH = 1024;

  /**
   * The furthest that Nexus draws a node from the origin, on either axis.
   */
  protected const MAX_COORDINATE = 1000000000;

  /**
   * Constructs a DiagramLayout.
   *
   * @param \Drupal\Core\KeyValueStore\KeyValueFactoryInterface $keyValueFactory
   *   The key-value store factory.
   */
  public function __construct(protected KeyValueFactoryInterface $keyValueFactory) {}

  /**
   * Returns the saved layout.
   *
   * @return array<int|string, array{x: int, y: int}>
   *   The position of each node, keyed by the id that Nexus gives it, or an
   *   empty array when no layout is saved.
   */
  public function load(): array {
    $layout = $this->store()->get(self::KEY, []);

    return is_array($layout) ? $layout : [];
  }

  /**
   * Saves a layout in place of the earlier one.
   *
   * @param array<int|string, array{x: int, y: int}> $layout
   *   The layout, as parse() returns it.
   */
  public function save(array $layout): void {
    $this->store()->set(self::KEY, $layout);
  }

  /**
   * Removes the saved layout.
   */
  public function reset(): void {
    $this->store()->delete(self::KEY);
  }

  /**
   * Reads a layout from the JSON that a browser sends.
   *
   * @param string $json
   *   The JSON: an object with the x and y of each node, keyed by node id.
   *
   * @return array<int|string, array{x: int, y: int}>|null
   *   The layout, or NULL when any part of the JSON is not valid.
   */
  public static function parse(string $json): ?array {
    if (strlen($json) > self::MAX_LENGTH) {
      return NULL;
    }

    $data = json_decode($json, FALSE, 3);

    if (!$data instanceof \stdClass) {
      return NULL;
    }

    $layout = [];

    foreach (get_object_vars($data) as $id => $position) {
      $x = self::coordinate($position, 'x');
      $y = self::coordinate($position, 'y');

      if ($x === NULL || $y === NULL || $id === '' || strlen((string) $id) > self::MAX_ID_LENGTH) {
        return NULL;
      }

      $layout[$id] = ['x' => $x, 'y' => $y];
    }

    return $layout === [] ? NULL : $layout;
  }

  /**
   * Returns a coordinate of a position, or NULL when it is not valid.
   */
  protected static function coordinate(mixed $position, string $axis): ?int {
    $value = $position instanceof \stdClass ? $position->{$axis} ?? NULL : NULL;

    if ((!is_int($value) && !is_float($value)) || abs($value) > self::MAX_COORDINATE) {
      return NULL;
    }

    return (int) round($value);
  }

  /**
   * Returns the key-value store of the module.
   */
  protected function store(): KeyValueStoreInterface {
    return $this->keyValueFactory->get(self::COLLECTION);
  }

}
