<?php

declare(strict_types=1);

namespace Drupal\drexus;

/**
 * The bundles of a content model and the references between them.
 *
 * A bundle's id is its entity type and bundle, such as 'node.article', as in
 * Nexus. The graph has the references that Nexus draws between bundles. It
 * leaves out references with no target bundles, which Nexus draws to an "Any"
 * placeholder.
 *
 * @see https://github.com/drevops/nexus/blob/1.3.0/src/parser.js
 */
class ContentModelGraph {

  /**
   * The field types that Nexus draws as references.
   */
  protected const REFERENCE_TYPES = ['entity_reference', 'entity_reference_revisions'];

  /**
   * The config names of each bundle and its fields, keyed by bundle id.
   *
   * @var array<string, string[]>
   */
  protected array $names = [];

  /**
   * The config names of field storages, keyed by entity type and field name.
   *
   * @var array<string, string>
   */
  protected array $storageNames = [];

  /**
   * The bundles that have config or fields, keyed by entity type.
   *
   * @var array<string, string[]>
   */
  protected array $bundles = [];

  /**
   * The ids that each bundle references or is referenced by, as array keys.
   *
   * @var array<string, array<string, true>>
   */
  protected array $links = [];

  /**
   * Constructs a ContentModelGraph.
   *
   * @param array<string, array<string, mixed>> $config
   *   The content model config, keyed by config name.
   */
  public function __construct(protected array $config) {
    $sources = [];

    foreach ($config as $name => $data) {
      if (str_starts_with($name, ContentModelReader::STORAGE_PREFIX)) {
        $this->storageNames[$this->storageKey($data)] = $name;
      }
      elseif (str_starts_with($name, ContentModelReader::FIELD_PREFIX)) {
        $entity_type = $this->text($data, 'entity_type');
        $bundle = $this->text($data, 'bundle');

        // Nexus draws no other entity type from its fields.
        if ($bundle !== '' && ($entity_type === 'user' || isset(ContentModelReader::BUNDLE_PREFIXES[$entity_type]))) {
          $sources[$name] = $this->addName($entity_type, $bundle, $name);
        }
      }
      else {
        $this->addBundle($name);
      }
    }

    // A negated list depends on every bundle, so resolve targets last.
    foreach ($sources as $name => $id) {
      foreach ($this->targetIds($config[$name]) as $target_id) {
        $this->links[$id][$target_id] = TRUE;
        $this->links[$target_id][$id] = TRUE;
      }
    }
  }

  /**
   * Returns the ids of a bundle and the bundles around it.
   *
   * @param string $id
   *   The id of the bundle to start from.
   * @param int $depth
   *   The number of references to follow, in either direction.
   *
   * @return string[]
   *   The ids, from the nearest to the farthest. They can include the target of
   *   a reference that has no config.
   */
  public function reach(string $id, int $depth): array {
    $visited = [$id => TRUE];
    $edge = [$id => TRUE];

    for ($step = 0; $step < $depth && $edge !== []; $step++) {
      $next = [];

      foreach (array_keys($edge) as $edge_id) {
        $next += $this->links[$edge_id] ?? [];
      }

      $edge = array_diff_key($next, $visited);
      $visited += $edge;
    }

    return array_keys($visited);
  }

  /**
   * Returns the config of bundles, their fields and the storages of the fields.
   *
   * A negated list of target bundles becomes the list of bundles that it
   * resolves to in the whole model. Nexus would resolve it from the returned
   * bundles only.
   *
   * @param string[] $ids
   *   The ids of the bundles.
   *
   * @return array<string, array<string, mixed>>
   *   The config, keyed by config name.
   */
  public function configOf(array $ids): array {
    $config = [];
    $names = array_merge(...array_map(fn(string $id): array => $this->names[$id] ?? [], $ids));

    foreach ($names as $name) {
      $data = $this->config[$name];

      if (!str_starts_with($name, ContentModelReader::FIELD_PREFIX)) {
        $config[$name] = $data;

        continue;
      }

      $storage_name = $this->storageNames[$this->storageKey($data)] ?? NULL;

      if ($storage_name !== NULL) {
        $config[$storage_name] = $this->config[$storage_name];
      }

      $config[$name] = $this->resolveNegation($data);
    }

    return $config;
  }

  /**
   * Returns the config of a field with its negated target bundles resolved.
   *
   * @param array<string, mixed> $data
   *   The config of the field.
   *
   * @return array<string, mixed>
   *   The config. A field with no negated list stays as it is.
   */
  protected function resolveNegation(array $data): array {
    if (!$this->isReference($data) || !$this->isNegated($data)) {
      return $data;
    }

    $bundles = $this->targetBundles($data);
    $data['settings']['handler_settings']['target_bundles'] = array_combine($bundles, $bundles);
    $data['settings']['handler_settings']['negate'] = FALSE;

    return $data;
  }

  /**
   * Adds a bundle from the name of its config.
   */
  protected function addBundle(string $name): void {
    foreach (ContentModelReader::BUNDLE_PREFIXES as $entity_type => $prefix) {
      if (str_starts_with($name, $prefix)) {
        $this->addName($entity_type, substr($name, strlen($prefix)), $name);
      }
    }
  }

  /**
   * Adds a config name to a bundle and returns the bundle's id.
   */
  protected function addName(string $entity_type, string $bundle, string $name): string {
    $id = $entity_type . '.' . $bundle;

    if (!isset($this->names[$id])) {
      $this->bundles[$entity_type][] = $bundle;
    }

    $this->names[$id][] = $name;

    return $id;
  }

  /**
   * Returns the ids of the bundles that a field references.
   *
   * @param array<string, mixed> $data
   *   The config of the field.
   *
   * @return string[]
   *   The ids. A reference with no target bundles gives none.
   */
  protected function targetIds(array $data): array {
    if (!$this->isReference($data)) {
      return [];
    }

    $target_type = $this->targetType($data);

    return array_map(static fn(string $bundle): string => $target_type . '.' . $bundle, $this->targetBundles($data));
  }

  /**
   * Returns the target bundles of a reference field.
   *
   * @param array<string, mixed> $data
   *   The config of the field.
   *
   * @return string[]
   *   The bundles. An empty array stands for any bundle.
   */
  protected function targetBundles(array $data): array {
    $listed = $data['settings']['handler_settings']['target_bundles'] ?? NULL;
    // Nexus reads the keys, and takes a JSON array for an empty list.
    $bundles = is_array($listed) && !array_is_list($listed) ? array_map(strval(...), array_keys($listed)) : [];

    if (!$this->isNegated($data)) {
      return $bundles;
    }

    return array_values(array_diff($this->bundles[$this->targetType($data)] ?? [], $bundles));
  }

  /**
   * Checks whether Nexus draws a field as a reference.
   *
   * @param array<string, mixed> $data
   *   The config of the field.
   */
  protected function isReference(array $data): bool {
    $type = $this->text($data, 'field_type') ?: $this->text($this->storage($data), 'type');

    return in_array($type, self::REFERENCE_TYPES, TRUE) && $this->targetType($data) !== '';
  }

  /**
   * Checks whether the target bundles of a field are the excluded ones.
   *
   * @param array<string, mixed> $data
   *   The config of the field.
   */
  protected function isNegated(array $data): bool {
    return in_array($data['settings']['handler_settings']['negate'] ?? NULL, [TRUE, 1, '1'], TRUE);
  }

  /**
   * Returns the entity type that a field references, or an empty string.
   *
   * @param array<string, mixed> $data
   *   The config of the field.
   */
  protected function targetType(array $data): string {
    $settings = $this->storage($data)['settings'] ?? [];

    return is_array($settings) ? $this->text($settings, 'target_type') : '';
  }

  /**
   * Returns the config of the storage of a field, or an empty array.
   *
   * @param array<string, mixed> $data
   *   The config of the field.
   *
   * @return array<string, mixed>
   *   The config of the storage.
   */
  protected function storage(array $data): array {
    $name = $this->storageNames[$this->storageKey($data)] ?? NULL;

    return $name === NULL ? [] : $this->config[$name];
  }

  /**
   * Returns the key that a field shares with its storage.
   *
   * @param array<string, mixed> $data
   *   The config of the field or the storage.
   */
  protected function storageKey(array $data): string {
    return $this->text($data, 'entity_type') . '.' . $this->text($data, 'field_name');
  }

  /**
   * Returns a value as text, or an empty string when it can't be text.
   *
   * @param array<string, mixed> $data
   *   The config data.
   * @param string $key
   *   The key of the value.
   */
  protected function text(array $data, string $key): string {
    $value = $data[$key] ?? '';

    return is_scalar($value) ? (string) $value : '';
  }

}
