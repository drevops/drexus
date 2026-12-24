<?php

declare(strict_types=1);

namespace Drupal\drexus;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Config\ConfigDirectoryNotDefinedException;
use Drupal\Core\Config\StorageException;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Utility\Error;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * Reads the content model config from the active config or the sync directory.
 */
class ContentModelReader {

  use StringTranslationTrait;

  /**
   * The config name prefix of the bundles of each supported entity type.
   */
  public const BUNDLE_PREFIXES = [
    'node' => 'node.type.',
    'taxonomy_term' => 'taxonomy.vocabulary.',
    'media' => 'media.type.',
    'paragraph' => 'paragraphs.paragraphs_type.',
    'block_content' => 'block_content.type.',
  ];

  /**
   * The config name prefix of field storages.
   */
  public const STORAGE_PREFIX = 'field.storage.';

  /**
   * The config name prefix of fields.
   */
  public const FIELD_PREFIX = 'field.field.';

  /**
   * The keys that the Nexus parser reads from a bundle's config.
   */
  protected const BUNDLE_KEYS = ['name', 'label', 'description'];

  /**
   * The keys that the Nexus parser reads, per config name prefix.
   *
   * A dot separates the levels of a nested key.
   */
  protected const KEYS = [
    self::BUNDLE_PREFIXES['node'] => self::BUNDLE_KEYS,
    self::BUNDLE_PREFIXES['taxonomy_term'] => self::BUNDLE_KEYS,
    self::BUNDLE_PREFIXES['media'] => self::BUNDLE_KEYS,
    self::BUNDLE_PREFIXES['paragraph'] => self::BUNDLE_KEYS,
    self::BUNDLE_PREFIXES['block_content'] => self::BUNDLE_KEYS,
    self::STORAGE_PREFIX => [
      'entity_type',
      'field_name',
      'type',
      'cardinality',
      'settings.target_type',
      'settings.allowed_values',
      'settings.allowed_values_function',
    ],
    self::FIELD_PREFIX => [
      'entity_type',
      'bundle',
      'field_name',
      'field_type',
      'label',
      'description',
      'required',
      'translatable',
      'default_value',
      'settings.handler_settings.target_bundles',
      'settings.handler_settings.negate',
    ],
  ];

  /**
   * Constructs a ContentModelReader.
   *
   * @param \Drupal\Core\Config\StorageInterface $activeStorage
   *   The active config storage.
   * @param \Closure(): \Drupal\Core\Config\StorageInterface $syncStorage
   *   Returns the storage of the config sync directory. It throws when the
   *   directory is not defined or its extension list is malformed.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerFactory
   *   The logger factory.
   */
  public function __construct(
    #[Autowire(service: 'config.storage')]
    protected StorageInterface $activeStorage,
    #[AutowireServiceClosure('config.storage.sync')]
    protected \Closure $syncStorage,
    #[Autowire(service: 'logger.factory')]
    protected LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Returns the content model config of a source, keyed by config name.
   *
   * @param bool $sync
   *   Whether to read the sync directory instead of the active config.
   *
   * @return array<string, array<string, mixed>>|\Drupal\Core\StringTranslation\TranslatableMarkup
   *   The keys that Nexus reads from each config object, keyed by config name,
   *   or the message that explains why there is no complete model to draw.
   */
  public function read(bool $sync): array|TranslatableMarkup {
    return $sync ? $this->syncConfig() : $this->activeConfig();
  }

  /**
   * Checks whether a source has a bundle.
   *
   * The arguments can hold any text: they are compared with the names that the
   * storage lists, and never passed to it.
   *
   * @param bool $sync
   *   Whether to check the sync directory instead of the active config.
   * @param string $entity_type
   *   The entity type, such as 'node'.
   * @param string $bundle
   *   The bundle.
   *
   * @return bool|null
   *   Whether the source has the bundle, or NULL when it can't be listed.
   */
  public function hasBundle(bool $sync, string $entity_type, string $bundle): ?bool {
    $prefix = self::BUNDLE_PREFIXES[$entity_type] ?? NULL;

    if ($prefix === NULL) {
      return FALSE;
    }

    try {
      $names = $this->failOnWarning(fn(): array => ($sync ? ($this->syncStorage)() : $this->activeStorage)->listAll($prefix));

      return in_array($prefix . $bundle, $names, TRUE);
    }
    catch (\Throwable) {
      return NULL;
    }
  }

  /**
   * Returns the active content model config, keyed by config name.
   *
   * @return array<string, array<string, mixed>>|\Drupal\Core\StringTranslation\TranslatableMarkup
   *   The keys that Nexus reads from each config object, keyed by config name,
   *   or the message that explains why there is no complete model to draw.
   */
  protected function activeConfig(): array|TranslatableMarkup {
    $keys_by_name = $this->keysByName($this->activeStorage);
    $data_by_name = $keys_by_name === [] ? [] : $this->activeStorage->readMultiple(array_keys($keys_by_name));
    $config = [];
    $name = NULL;

    try {
      // A cached storage leaves a corrupt object out of what it returns.
      foreach ($keys_by_name as $name => $keys) {
        $config[$name] = $this->pickReadable($name, $data_by_name[$name] ?? FALSE, $keys, 'The config object is missing, empty or corrupt.');
      }
    }
    catch (StorageException $exception) {
      $message = 'The content model diagram could not read @name from the active config. ' . Error::DEFAULT_ERROR_MESSAGE;
      Error::logException($this->loggerFactory->get('drexus'), $exception, $message, ['@name' => $name], LogLevel::WARNING);

      return $this->t('The config object @name in the active config is empty or could not be read, so there is no complete content model to draw. The site log has the details.', ['@name' => $name]);
    }

    if (!$this->holdsBundle($config)) {
      return $this->t('The site has no content model config.');
    }

    return $config;
  }

  /**
   * Returns the content model config in the sync directory.
   *
   * @return array<string, array<string, mixed>>|\Drupal\Core\StringTranslation\TranslatableMarkup
   *   The keys that Nexus reads from each config object, keyed by config name,
   *   or the message that explains why there is no complete model to draw.
   */
  protected function syncConfig(): array|TranslatableMarkup {
    $config = [];
    $name = NULL;

    try {
      $storage = $this->failOnWarning($this->syncStorage);
      $keys_by_name = $this->failOnWarning(fn(): array => $this->keysByName($storage));

      // Read 1 object at a time, so the message can name the broken file.
      foreach ($keys_by_name as $name => $keys) {
        $config[$name] = $this->pickReadable($name, $this->failOnWarning(fn(): mixed => $storage->read($name)), $keys, 'The file is missing, empty or does not hold a YAML mapping.');
      }
    }
    catch (ConfigDirectoryNotDefinedException) {
      return $this->t("The site has no config sync directory. Set \$settings['config_sync_directory'] in settings.php.");
    }
    // A YAML file that holds only text causes a TypeError in core.
    catch (\Throwable $exception) {
      $message = 'The content model diagram could not read @name from the config sync directory. ' . Error::DEFAULT_ERROR_MESSAGE;
      Error::logException($this->loggerFactory->get('drexus'), $exception, $message, ['@name' => $name ?? 'the config list'], LogLevel::WARNING);

      if ($name === NULL) {
        return $this->t('The config sync directory could not be read. The site log has the details.');
      }

      return $this->t('The file @file in the config sync directory is empty or could not be read, so there is no complete content model to draw. The site log has the details.', ['@file' => $name . '.yml']);
    }

    if (!$this->holdsBundle($config)) {
      return $this->t('The config sync directory is missing, cannot be read or has no content model config.');
    }

    return $config;
  }

  /**
   * Runs a callback, and throws when it causes a PHP warning.
   *
   * The file storage of core continues after a warning when it can't open the
   * directory or a file.
   *
   * @param \Closure(): T $callback
   *   The callback.
   *
   * @return T
   *   What the callback returns.
   *
   * @throws \Throwable
   *   An \ErrorException when the callback causes a warning that the @ operator
   *   doesn't silence, or what the callback throws.
   *
   * @template T
   */
  protected function failOnWarning(\Closure $callback): mixed {
    // Report warnings during the call, so a site that reports none still gets
    // the exception. Only the @ operator lowers the level then.
    $original = error_reporting();
    $reporting = $original | E_WARNING;
    error_reporting($reporting);

    $previous = set_error_handler(static function (int $level, string $message, string $file, int $line) use ($reporting, &$previous): bool {
      if ($level !== E_WARNING || error_reporting() !== $reporting) {
        return $previous !== NULL && $previous($level, $message, $file, $line) !== FALSE;
      }

      throw new \ErrorException($message, 0, $level, $file, $line);
    });

    try {
      return $callback();
    }
    finally {
      restore_error_handler();
      error_reporting($original);
    }
  }

  /**
   * Checks whether config holds a bundle, which Nexus needs to draw a model.
   *
   * @param array<string, array<string, mixed>> $config
   *   The content model config, keyed by config name.
   */
  protected function holdsBundle(array $config): bool {
    foreach (array_keys($config) as $name) {
      foreach (self::BUNDLE_PREFIXES as $prefix) {
        if (str_starts_with($name, $prefix)) {
          return TRUE;
        }
      }
    }

    return FALSE;
  }

  /**
   * Returns the keys to read from each content model object in a storage.
   *
   * @return array<string, string[]>
   *   The keys, keyed by config name.
   */
  protected function keysByName(StorageInterface $storage): array {
    $keys_by_name = [];

    foreach (self::KEYS as $prefix => $keys) {
      $keys_by_name += array_fill_keys($storage->listAll($prefix), $keys);
    }

    return $keys_by_name;
  }

  /**
   * Returns the given keys of a config object that the page can hold.
   *
   * @param string $name
   *   The config name.
   * @param mixed $data
   *   What the storage read for the object.
   * @param string[] $keys
   *   The keys to keep.
   * @param string $problem
   *   The error for an object with no data.
   *
   * @return array<string, mixed>
   *   The kept keys and their values.
   *
   * @throws \Drupal\Core\Config\StorageException
   *   When the object has no data, or JSON can't hold the kept values.
   */
  protected function pickReadable(string $name, mixed $data, array $keys, string $problem): array {
    if (!is_array($data) || $data === []) {
      throw new StorageException($problem);
    }

    $picked = $this->pick($data, $keys);
    // A comparison nests config deeper than a single source does.
    $error = SettingsJson::error(['compare' => ['config' => [$name => $picked]]]);

    if ($error !== NULL) {
      throw new StorageException($error);
    }

    return $picked;
  }

  /**
   * Returns a copy of config data that holds only the given keys.
   *
   * @param array<string, mixed> $data
   *   The config data.
   * @param string[] $keys
   *   The keys to keep, with a dot between the levels of a nested key.
   *
   * @return array<string, mixed>
   *   The kept keys and their values. A key that the data lacks stays absent.
   */
  protected function pick(array $data, array $keys): array {
    $picked = [];

    foreach ($keys as $key) {
      $parents = explode('.', $key);
      $exists = FALSE;
      $value = NestedArray::getValue($data, $parents, $exists);

      if ($exists) {
        NestedArray::setValue($picked, $parents, $value);
      }
    }

    return $picked;
  }

}
