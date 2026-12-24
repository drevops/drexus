<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\Core\Config\ConfigDirectoryNotDefinedException;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Config\UnsupportedDataTypeConfigException;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\drexus\ContentModelReader;
use Drupal\drexus\Controller\DiagramController;
use Drupal\drexus\DiagramLayout;
use Drupal\drexus\EditLinks;
use Drupal\drexus\SettingsJson;
use Drupal\Tests\UnitTestCase;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LogLevel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tests the content model diagram controller.
 */
#[CoversClass(ContentModelReader::class)]
#[CoversClass(DiagramController::class)]
#[CoversClass(SettingsJson::class)]
#[Group('drexus')]
class DiagramControllerUnitTest extends UnitTestCase {

  /**
   * A content model that the page can draw.
   */
  protected const MODEL = ['node.type.article' => ['name' => 'Article']];

  /**
   * A content model where each content type references the next one.
   */
  protected const CHAIN = [
    'node.type.a' => ['name' => 'A <b>'],
    'node.type.b' => ['name' => 'B'],
    'node.type.c' => ['name' => 'C'],
    'node.type.d' => ['name' => 'D'],
    'field.storage.node.field_next' => ['entity_type' => 'node', 'field_name' => 'field_next', 'type' => 'entity_reference', 'settings' => ['target_type' => 'node']],
    'field.field.node.a.field_next' => ['entity_type' => 'node', 'bundle' => 'a', 'field_name' => 'field_next', 'field_type' => 'entity_reference', 'settings' => ['handler_settings' => ['target_bundles' => ['b' => 'b']]]],
    'field.field.node.b.field_next' => ['entity_type' => 'node', 'bundle' => 'b', 'field_name' => 'field_next', 'field_type' => 'entity_reference', 'settings' => ['handler_settings' => ['target_bundles' => ['c' => 'c']]]],
    'field.field.node.c.field_next' => ['entity_type' => 'node', 'bundle' => 'c', 'field_name' => 'field_next', 'field_type' => 'entity_reference', 'settings' => ['handler_settings' => ['target_bundles' => ['d' => 'd']]]],
  ];

  /**
   * Tests the render array and the config that each source hands to Nexus.
   *
   * @param array<string, array<string, mixed>> $storage_data
   *   The config in the storage of the source, keyed by config name.
   * @param array<string, array<string, mixed>> $expected_config
   *   The config expected in drupalSettings.
   */
  #[DataProvider('dataProviderDiagram')]
  public function testDiagram(array $storage_data, array $expected_config): void {
    $this->setUpContainer();

    $build = $this->controller($this->mockStorage($storage_data))->diagram(new Request());
    $sync_build = $this->syncBuild(fn(): StorageInterface => $this->mockStorage($storage_data));

    if ($expected_config === []) {
      $this->assertStringContainsString('The site has no content model config.', (string) $build['source']['#message_list']['error'][0]);
      $this->assertArrayNotHasKey('diagram', $build);
      $this->assertSame(['library' => ['drexus/page']], $build['#attached']);
      $this->assertSyncError('is missing, cannot be read or has no content model config', $sync_build);

      return;
    }

    $this->assertSame('html_tag', $build['diagram']['#type']);
    $this->assertSame('div', $build['diagram']['#tag']);
    $this->assertSame(['class' => ['drexus-diagram'], 'data-drexus-diagram' => TRUE], $build['diagram']['#attributes']);
    $this->assertSame(['drexus/diagram'], $build['diagram']['#attached']['library']);
    $this->assertSame(['config' => $expected_config, 'title' => 'My site', 'installCommand' => 'drexus:install-library'], $build['diagram']['#attached']['drupalSettings']['drexus']);
    $this->assertSame(0, $build['#cache']['max-age']);

    $this->assertStringContainsString('not the live content model', (string) $sync_build['source']['#message_list']['warning'][0]);
    $this->assertSame(['config' => $expected_config, 'title' => 'Sync: My site', 'installCommand' => 'drexus:install-library'], $sync_build['diagram']['#attached']['drupalSettings']['drexus']);
  }

  /**
   * Tests which source each query selects.
   *
   * @param array<string, mixed> $query
   *   The query parameters.
   * @param bool $sync
   *   Whether the query is expected to select the sync directory.
   */
  #[DataProvider('dataProviderSource')]
  public function testSource(array $query, bool $sync): void {
    $this->setUpContainer();

    $active = $this->mockStorage(['node.type.article' => ['name' => 'Active']]);
    $sync_storage = $sync ? fn(): StorageInterface => $this->mockStorage(['node.type.article' => ['name' => 'Sync']]) : $this->unusedSyncStorage();
    $build = $this->controller($active, $sync_storage)->diagram(new Request($query));

    $this->assertSame($sync ? 'Sync' : 'Active', $build['diagram']['#attached']['drupalSettings']['drexus']['config']['node.type.article']['name']);
    $this->assertSame($sync, isset($build['source']['#message_list']));
    $this->assertSame(['url.query_args:source'], $build['#cache']['contexts']);

    $links = $build['switch']['links']['#links'];
    $this->assertSame($sync ? [] : ['aria-current' => 'page'], $links['active']['attributes']);
    $this->assertSame($sync ? ['aria-current' => 'page'] : [], $links['sync']['attributes']);
  }

  /**
   * Provides data for testing the source selection.
   */
  public static function dataProviderSource(): array {
    return [
      'no parameter' => [[], FALSE],
      'active' => [['source' => 'active'], FALSE],
      'sync' => [['source' => 'sync'], TRUE],
      'empty' => [['source' => ''], FALSE],
      'other case' => [['source' => 'SYNC'], FALSE],
      'path' => [['source' => '../sync'], FALSE],
      'array' => [['source' => ['sync']], FALSE],
      'other parameter' => [['config' => 'sync'], FALSE],
    ];
  }

  /**
   * Tests the comparison of the active config with the sync directory.
   */
  public function testCompare(): void {
    $this->setUpContainer();

    $build = $this->controller($this->mockStorage(self::MODEL), fn(): StorageInterface => $this->mockStorage(self::CHAIN))->diagram(new Request(['source' => 'compare']));

    $settings = $build['diagram']['#attached']['drupalSettings']['drexus'];
    $this->assertSame(self::MODEL, $settings['config']);
    $this->assertSame('My site', $settings['title']);
    $this->assertEquals(['config' => self::CHAIN, 'title' => 'Sync directory'], $settings['compare']);
    $this->assertStringContainsString('compares the active config with the config sync directory', (string) $build['source']['#value']);

    $links = $build['switch']['links']['#links'];
    $this->assertSame([[], [], ['aria-current' => 'page']], array_column($links, 'attributes'));
    $this->assertSame(['source' => 'compare'], $links['compare']['url']->getOption('query'));
  }

  /**
   * Tests that a source with no model gives a message and no comparison.
   *
   * @param array<string, array<string, mixed>> $active
   *   The active config.
   * @param array<string, array<string, mixed>>|null $sync
   *   The config in the sync directory, or NULL for an undefined directory.
   * @param string $expected
   *   The expected message.
   */
  #[DataProvider('dataProviderCompareProblems')]
  public function testCompareProblems(array $active, ?array $sync, string $expected): void {
    $this->setUpContainer();

    $sync_storage = fn(): StorageInterface => $sync === NULL ? throw new ConfigDirectoryNotDefinedException('Not defined') : $this->mockStorage($sync);
    $build = $this->controller($this->mockStorage($active), $sync_storage)->diagram(new Request(['source' => 'compare']));

    $this->assertStringContainsString($expected, (string) $build['source']['#message_list']['error'][0]);
    $this->assertArrayNotHasKey('diagram', $build);
    $this->assertSame(['aria-current' => 'page'], $build['switch']['links']['#links']['compare']['attributes']);
  }

  /**
   * Provides data for testing a comparison with no model on 1 side.
   */
  public static function dataProviderCompareProblems(): array {
    return [
      'empty active config' => [[], self::MODEL, 'The site has no content model config.'],
      'empty sync directory' => [self::MODEL, [], 'The config sync directory is missing, cannot be read or has no content model config.'],
      'undefined sync directory' => [self::MODEL, NULL, 'The site has no config sync directory.'],
    ];
  }

  /**
   * Tests that the page of 1 bundle has no comparison.
   */
  public function testBundleCompare(): void {
    $this->setUpContainer();

    $build = $this->controller($this->mockStorage(self::MODEL), fn(): StorageInterface => $this->mockStorage(self::CHAIN))->bundleDiagram(new Request(['source' => 'compare']), 'node', 'article');

    $this->assertArrayNotHasKey('compare', $build['diagram']['#attached']['drupalSettings']['drexus']);
    $this->assertSame(['active', 'sync'], array_keys($build['switch']['links']['#links']));
  }

  /**
   * Tests that a layout with numeric ids stays a JSON object.
   */
  public function testLayoutWithNumericIds(): void {
    $this->setUpContainer();

    $build = $this->controller($this->mockStorage(self::MODEL), layout: [['x' => 1, 'y' => 2]])->diagram(new Request());

    $this->assertSame('{"0":{"x":1,"y":2}}', json_encode($build['diagram']['#attached']['drupalSettings']['drexus']['layout']));
  }

  /**
   * Tests that a broken sync directory gives a message and no diagram.
   *
   * @param mixed $data
   *   The data of the config object, or the error that reading it throws.
   * @param string $error
   *   The expected error in the log.
   */
  #[DataProvider('dataProviderBrokenSyncFile')]
  public function testBrokenSyncFile(mixed $data, string $error): void {
    $storage = $this->createMock(StorageInterface::class);
    $storage->method('listAll')->willReturnCallback(fn(string $prefix): array => $prefix === 'node.type.' ? ['node.type.article', 'node.type.page'] : []);
    $storage->method('read')->willReturnCallback(function (string $name) use ($data): mixed {
      if ($name === 'node.type.article') {
        return ['name' => 'Article'];
      }

      return $data instanceof \Throwable ? throw $data : $data;
    });

    $build = $this->syncBuild(fn(): StorageInterface => $storage, $this->mockLogger('node.type.page', $error));

    $this->assertSyncError('node.type.page.yml', $build);
    $this->assertStringNotContainsString($error, (string) $build['source']['#message_list']['error'][0]);
  }

  /**
   * Provides data for testing a broken file in the sync directory.
   */
  public static function dataProviderBrokenSyncFile(): array {
    return [
      'malformed YAML' => [new UnsupportedDataTypeConfigException('Malformed inline YAML string'), 'Malformed inline YAML string'],
      'text only' => [new \TypeError('Return value must be of type array'), 'Return value must be of type array'],
      'empty file' => [[], 'The file is missing, empty or does not hold a YAML mapping.'],
      'deleted file' => [FALSE, 'The file is missing, empty or does not hold a YAML mapping.'],
      'value that JSON cannot hold' => [['name' => NAN], 'Inf and NaN cannot be JSON encoded'],
      // The name is the 6th level of drupalSettings in a comparison.
      'nested too deep for a comparison' => [['name' => static::nestedArray(508)], 'Maximum stack depth exceeded'],
    ];
  }

  /**
   * Tests that a comparison sends the deepest config that the reader accepts.
   */
  public function testCompareDepth(): void {
    $this->setUpContainer();

    $sync = ['node.type.article' => ['name' => static::nestedArray(507)]];
    $build = $this->controller($this->mockStorage(self::MODEL), fn(): StorageInterface => $this->mockStorage($sync))->diagram(new Request(['source' => 'compare']));

    $this->assertNotFalse(json_encode($build['diagram']['#attached']['drupalSettings']));
  }

  /**
   * Returns an array with the given number of levels.
   *
   * @return array<int, mixed>
   *   The array.
   */
  protected static function nestedArray(int $levels): array {
    $nested = [];

    for ($level = 1; $level < $levels; $level++) {
      $nested = [$nested];
    }

    return $nested;
  }

  /**
   * Tests that a broken active object gives a message and no diagram.
   *
   * @param array<string, mixed>|false|null $data
   *   What the storage reads for the object, or NULL when it leaves it out.
   * @param string $error
   *   The expected error in the log.
   */
  #[DataProvider('dataProviderBrokenActiveObject')]
  public function testBrokenActiveObject(array|false|null $data, string $error): void {
    $this->setUpContainer();

    $storage = $this->createMock(StorageInterface::class);
    $storage->method('listAll')->willReturnCallback(fn(string $prefix): array => $prefix === 'node.type.' ? ['node.type.article', 'node.type.page'] : []);
    $storage->method('readMultiple')->willReturn(['node.type.article' => ['name' => 'Article']] + ($data === NULL ? [] : ['node.type.page' => $data]));

    $build = $this->controller($storage, logger_factory: $this->mockLogger('node.type.page', $error, 'active config'))->diagram(new Request());

    $message = (string) $build['source']['#message_list']['error'][0];
    $this->assertStringContainsString('node.type.page', $message);
    $this->assertStringNotContainsString($error, $message);
    $this->assertArrayNotHasKey('diagram', $build);
    $this->assertSame(['library' => ['drexus/page']], $build['#attached']);
  }

  /**
   * Provides data for testing a broken object in the active config.
   */
  public static function dataProviderBrokenActiveObject(): array {
    $corrupt = 'The config object is missing, empty or corrupt.';

    return [
      'left out of the list' => [NULL, $corrupt],
      'corrupt row' => [FALSE, $corrupt],
      'empty object' => [[], $corrupt],
      'invalid UTF-8' => [['name' => 'Caf' . "\xC3"], 'Malformed UTF-8 characters, possibly incorrectly encoded'],
      'not a number' => [['name' => NAN], 'Inf and NaN cannot be JSON encoded'],
    ];
  }

  /**
   * Tests that the diagram gets the command that replaces an existing library.
   */
  public function testInstallCommandWithExistingLibrary(): void {
    $this->setUpContainer();
    $root = vfsStream::setup('root', NULL, ['libraries' => ['nexus' => []]]);

    $controller = $this->controller($this->mockStorage(self::MODEL), root: $root->url());
    $settings = $controller->diagram(new Request())['diagram']['#attached']['drupalSettings']['drexus'];

    $this->assertSame('drexus:install-library --replace', $settings['installCommand']);
  }

  /**
   * Tests that a sync storage that can't be built gives a message.
   */
  public function testUndefinedSyncDirectory(): void {
    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->expects($this->never())->method('get');

    $build = $this->syncBuild(fn(): StorageInterface => throw new ConfigDirectoryNotDefinedException('Not defined'), $logger_factory);

    $this->assertSyncError("Set \$settings['config_sync_directory']", $build);
  }

  /**
   * Tests that a malformed extension list gives a message.
   */
  public function testBrokenSyncStorage(): void {
    $build = $this->syncBuild(fn(): StorageInterface => throw new UnsupportedDataTypeConfigException('Broken core.extension'), $this->mockLogger('the config list', 'Broken core.extension'));

    $this->assertSyncError('The config sync directory could not be read.', $build);
  }

  /**
   * Asserts that the page shows an error in place of the diagram.
   *
   * @param string $expected
   *   The text expected in the error.
   * @param array<string, mixed> $build
   *   The render array of the page.
   */
  protected function assertSyncError(string $expected, array $build): void {
    $this->assertStringContainsString($expected, (string) $build['source']['#message_list']['error'][0]);
    $this->assertArrayNotHasKey('diagram', $build);
    $this->assertSame(['library' => ['drexus/page']], $build['#attached']);
    $this->assertSame(['aria-current' => 'page'], $build['switch']['links']['#links']['sync']['attributes']);
  }

  /**
   * Returns the page for the sync directory.
   *
   * @param \Closure $sync_storage
   *   Returns the sync storage.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface|null $logger_factory
   *   The logger factory, or NULL when nothing is logged.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function syncBuild(\Closure $sync_storage, ?LoggerChannelFactoryInterface $logger_factory = NULL): array {
    $active = $this->createMock(StorageInterface::class);
    $active->expects($this->never())->method($this->anything());

    $this->setUpContainer();

    return $this->controller($active, $sync_storage, logger_factory: $logger_factory)->diagram(new Request(['source' => 'sync']));
  }

  /**
   * Returns a logger factory that expects 1 warning about a config object.
   *
   * @param string $name
   *   The expected config name.
   * @param string $error
   *   The expected error.
   * @param string $source
   *   The config source that the warning names.
   */
  protected function mockLogger(string $name, string $error, string $source = 'config sync directory'): LoggerChannelFactoryInterface {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger->expects($this->once())->method('log')->willReturnCallback(function (string $level, string $message, array $context) use ($name, $error, $source): void {
      $this->assertSame(LogLevel::WARNING, $level);
      $this->assertStringContainsString($source, $message);
      $this->assertStringContainsString('(line %line of %file)', $message);
      $this->assertSame($name, $context['@name']);
      $this->assertSame($error, (string) $context['@message']);
      $this->assertInstanceOf(\Throwable::class, $context['exception']);
    });

    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->expects($this->once())->method('get')->with('drexus')->willReturn($logger);

    return $logger_factory;
  }

  /**
   * Returns the controller.
   *
   * @param \Drupal\Core\Config\StorageInterface $active
   *   The active storage.
   * @param \Closure|null $sync_storage
   *   Returns the sync storage, or NULL for one that must stay unused.
   * @param \Drupal\Core\Theme\ThemeManagerInterface|null $theme_manager
   *   The theme manager, or NULL for one with the Stark theme.
   * @param string $root
   *   The Drupal root.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface|null $logger_factory
   *   The logger factory, or NULL when the test checks no log.
   * @param array<int|string, array<string, int>> $layout
   *   The saved layout.
   */
  protected function controller(StorageInterface $active, ?\Closure $sync_storage = NULL, ?ThemeManagerInterface $theme_manager = NULL, string $root = '/nonexistent', ?LoggerChannelFactoryInterface $logger_factory = NULL, array $layout = []): DiagramController {
    $diagram_layout = $this->createMock(DiagramLayout::class);
    $diagram_layout->method('load')->willReturn($layout);
    $logger_factory ??= $this->createMock(LoggerChannelFactoryInterface::class);
    $reader = new ContentModelReader($active, $sync_storage ?? $this->unusedSyncStorage(), $logger_factory);
    $controller = new DiagramController($reader, $this->createMock(EditLinks::class), $diagram_layout, $theme_manager ?? $this->mockThemeManager('stark'), $root);
    $controller->setLoggerFactory($logger_factory);

    return $controller;
  }

  /**
   * Tests the parts of the page for 1 bundle.
   *
   * @param array<string, mixed> $query
   *   The query parameters.
   * @param int $depth
   *   The expected depth.
   * @param string[] $expected
   *   The names of the expected config.
   */
  #[DataProvider('dataProviderBundleDiagram')]
  public function testBundleDiagram(array $query, int $depth, array $expected): void {
    $this->setUpContainer();

    $storage = $this->mockStorage(self::CHAIN);
    $build = $this->controller($storage, fn(): StorageInterface => $storage)->bundleDiagram(new Request($query), 'node', 'a');

    $settings = $build['diagram']['#attached']['drupalSettings']['drexus'];
    $this->assertSame($expected, array_values(preg_grep('/^node\.type\./', array_keys($settings['config'])) ?: []));
    $this->assertSame(isset($query['source']) ? 'Sync: A <b>: My site' : 'A <b>: My site', $settings['title']);
    $this->assertSame('Content model: A &lt;b&gt;', (string) $build['#title']);
    $this->assertStringContainsString('A &lt;b&gt;', (string) $build['scope']['#value']);
    $this->assertStringContainsString('content type', (string) $build['scope']['#value']);
    $this->assertSame(['url.query_args:source', 'route', 'url.query_args:depth'], $build['#cache']['contexts']);

    $source = isset($query['source']) ? ['source' => 'sync'] : [];
    $full = $build['scope']['full']['#url'];
    $this->assertSame('drexus.diagram', $full->getRouteName());
    $this->assertSame($source, $full->getOption('query') ?? []);

    foreach (array_values($build['depth']['links']['#links']) as $index => $link) {
      $this->assertSame($index + 1 === $depth ? ['aria-current' => 'page'] : [], $link['attributes']);
      $this->assertSame(['entity_type' => 'node', 'bundle' => 'a'], $link['url']->getRouteParameters());
      $this->assertSame(($index === 0 ? [] : ['depth' => $index + 1]) + $source, $link['url']->getOption('query') ?? []);
    }
  }

  /**
   * Provides data for testing the page for 1 bundle.
   */
  public static function dataProviderBundleDiagram(): array {
    $names = ['node.type.a', 'node.type.b', 'node.type.c', 'node.type.d'];

    return [
      'default depth' => [[], 1, array_slice($names, 0, 2)],
      'depth 1' => [['depth' => '1'], 1, array_slice($names, 0, 2)],
      'depth 2' => [['depth' => '2'], 2, array_slice($names, 0, 3)],
      'depth 3' => [['depth' => '3'], 3, $names],
      'sync' => [['source' => 'sync', 'depth' => '2'], 2, array_slice($names, 0, 3)],
    ];
  }

  /**
   * Tests that a request for an unknown bundle or depth is not found.
   *
   * @param array<string, mixed> $query
   *   The query parameters.
   * @param string $entity_type
   *   The entity type in the path.
   * @param string $bundle
   *   The bundle in the path.
   */
  #[DataProvider('dataProviderBundleNotFound')]
  public function testBundleNotFound(array $query, string $entity_type, string $bundle): void {
    $this->setUpContainer();

    $storage = $this->mockStorage(self::CHAIN + ['field.storage.user.x' => ['type' => 'string']]);
    $controller = $this->controller($storage, fn(): StorageInterface => $this->mockStorage(self::MODEL));

    $this->expectException(NotFoundHttpException::class);
    $controller->bundleDiagram(new Request($query), $entity_type, $bundle);
  }

  /**
   * Provides data for testing requests that are not found.
   */
  public static function dataProviderBundleNotFound(): array {
    return [
      'unknown bundle' => [[], 'node', 'missing'],
      'other case' => [[], 'node', 'A'],
      'bundle of another type' => [[], 'media', 'a'],
      'unsupported entity type' => [[], 'user', 'user'],
      'config prefix as entity type' => [[], 'node.type.', 'a'],
      'path as bundle' => [[], 'node', '../a'],
      'bundle of the other source' => [['source' => 'sync'], 'node', 'a'],
      'depth 0' => [['depth' => '0'], 'node', 'a'],
      'negative depth' => [['depth' => '-1'], 'node', 'a'],
      'depth over the maximum' => [['depth' => '4'], 'node', 'a'],
      'depth with a leading zero' => [['depth' => '01'], 'node', 'a'],
      'decimal depth' => [['depth' => '1.0'], 'node', 'a'],
      'text depth' => [['depth' => '1 OR 1'], 'node', 'a'],
      'empty depth' => [['depth' => ''], 'node', 'a'],
      'array depth' => [['depth' => ['1']], 'node', 'a'],
    ];
  }

  /**
   * Tests a bundle that is deleted while the page reads the config.
   */
  public function testBundleDeletedDuringRead(): void {
    $this->setUpContainer();

    $calls = 0;
    $storage = $this->createMock(StorageInterface::class);
    $storage->method('listAll')->willReturnCallback(function (string $prefix) use (&$calls): array {
      if ($prefix !== 'node.type.') {
        return [];
      }

      // The check lists the bundle before the read.
      return $calls++ < 1 ? ['node.type.article', 'node.type.page'] : ['node.type.page'];
    });
    $storage->method('readMultiple')->willReturn(['node.type.page' => ['name' => 'Page']]);

    $this->expectException(NotFoundHttpException::class);
    $this->controller($storage, fn(): StorageInterface => $this->mockStorage([]))->bundleDiagram(new Request(), 'node', 'article');
  }

  /**
   * Tests where the source links of the page for 1 bundle lead.
   */
  public function testBundleSourceLinks(): void {
    $this->setUpContainer();

    $both = $this->controller($this->mockStorage(self::MODEL), fn(): StorageInterface => $this->mockStorage(self::MODEL))->bundleDiagram(new Request(['depth' => '2']), 'node', 'article');
    $sync_url = $both['switch']['links']['#links']['sync']['url'];
    $this->assertSame('drexus.bundle_diagram', $sync_url->getRouteName());
    $this->assertSame(['depth' => 2, 'source' => 'sync'], $sync_url->getOption('query'));

    foreach ([fn(): StorageInterface => $this->mockStorage(self::CHAIN), fn(): StorageInterface => throw new ConfigDirectoryNotDefinedException('Not defined')] as $sync_storage) {
      $build = $this->controller($this->mockStorage(self::MODEL), $sync_storage)->bundleDiagram(new Request(), 'node', 'article');
      $links = $build['switch']['links']['#links'];
      $this->assertSame('drexus.bundle_diagram', $links['active']['url']->getRouteName());
      $this->assertSame('drexus.diagram', $links['sync']['url']->getRouteName());
      $this->assertSame(['source' => 'sync'], $links['sync']['url']->getOption('query'));
    }
  }

  /**
   * Tests the page for 1 bundle when its source can't be read.
   */
  public function testBundleDiagramOfBrokenSource(): void {
    $this->setUpContainer();

    $build = $this->controller($this->mockStorage(self::MODEL), fn(): StorageInterface => throw new ConfigDirectoryNotDefinedException('Not defined'))->bundleDiagram(new Request(['source' => 'sync']), 'node', 'article');

    $this->assertStringContainsString('has no config sync directory', (string) $build['source']['#message_list']['error'][0]);
    $this->assertArrayNotHasKey('diagram', $build);
    $this->assertSame('drexus.diagram', $build['full']['#url']->getRouteName());

    $link = $build['switch']['links']['#links']['sync'];
    $this->assertSame(['aria-current' => 'page'], $link['attributes']);
    $this->assertSame('drexus.bundle_diagram', $link['url']->getRouteName());
    $this->assertSame(['source' => 'sync'], $link['url']->getOption('query'));
  }

  /**
   * Tests that the page for 1 bundle leaves out annotations of other bundles.
   */
  public function testBundleAnnotations(): void {
    $module_handler = $this->createMock(ModuleHandlerInterface::class);
    $module_handler->method('alter')->willReturnCallback(function (string $type, array &$data): void {
      $data['nodes'] = [['id' => 'near', 'attach' => 'node.b'], ['id' => 'far', 'attach' => 'node.d']];
    });
    $this->setUpContainer($module_handler);

    $storage = $this->mockStorage(self::CHAIN);
    $build = $this->controller($storage, fn(): StorageInterface => $storage)->bundleDiagram(new Request(), 'node', 'a');

    $this->assertSame(['nodes' => [['id' => 'near', 'attach' => 'node.b']]], $build['diagram']['#attached']['drupalSettings']['drexus']['annotations']);
  }

  /**
   * Returns a storage that holds the given config.
   *
   * @param array<string, array<string, mixed>> $data
   *   The config, keyed by config name.
   */
  protected function mockStorage(array $data): StorageInterface {
    $storage = $this->createMock(StorageInterface::class);
    $storage->method('listAll')->willReturnCallback(fn(string $prefix): array => array_values(array_filter(array_keys($data), fn(string $name): bool => str_starts_with($name, $prefix))));
    $storage->method('read')->willReturnCallback(fn(string $name): array|false => $data[$name] ?? FALSE);
    $storage->method('readMultiple')->willReturnCallback(function (array $names) use ($data): array {
      $this->assertNotEmpty($names, 'The storage is never asked for an empty list of names.');

      return array_intersect_key($data, array_flip($names));
    });

    return $storage;
  }

  /**
   * Returns a sync storage that fails the test when the controller asks for it.
   */
  protected function unusedSyncStorage(): \Closure {
    return fn(): StorageInterface => throw new \LogicException('The active source never uses the sync storage.');
  }

  /**
   * Tests the dark mode classes sent for the theme that renders the page.
   *
   * @param string $theme
   *   The machine name of the active theme.
   * @param string[] $base_themes
   *   The base themes of the active theme, from the nearest parent.
   * @param string[]|null $expected
   *   The expected classes, or NULL when the setting is absent.
   */
  #[DataProvider('dataProviderDarkModeClasses')]
  public function testDarkModeClasses(string $theme, array $base_themes, ?array $expected): void {
    $this->setUpContainer();

    $controller = $this->controller($this->mockStorage(self::MODEL), theme_manager: $this->mockThemeManager($theme, $base_themes));
    $settings = $controller->diagram(new Request())['diagram']['#attached']['drupalSettings']['drexus'];

    $this->assertSame($expected !== NULL, array_key_exists('darkModeClasses', $settings));
    $this->assertSame($expected, $settings['darkModeClasses'] ?? NULL);
  }

  /**
   * Provides data for testing the dark mode classes.
   */
  public static function dataProviderDarkModeClasses(): array {
    return [
      'Claro' => ['claro', [], []],
      'Default Admin' => ['default_admin', [], ['dark-mode', 'gin--dark-mode']],
      'Gin on Claro' => ['gin', ['claro'], ['gin--dark-mode']],
      'standalone Gin' => ['gin', [], ['gin--dark-mode']],
      'sub-theme of Gin' => ['my_admin', ['gin', 'claro'], ['gin--dark-mode']],
      'sub-theme of Default Admin' => ['my_admin', ['default_admin'], ['dark-mode', 'gin--dark-mode']],
      'nearest base theme wins' => ['my_admin', ['gin', 'default_admin'], ['gin--dark-mode']],
      'sub-theme of Claro' => ['my_admin', ['claro'], NULL],
      'unsupported theme' => ['stark', [], NULL],
      'unsupported theme with an unsupported base' => ['my_theme', ['stable9'], NULL],
    ];
  }

  /**
   * Tests the annotations sent for what the alter hook leaves in the array.
   *
   * @param mixed $altered
   *   The annotations after the alter hook.
   * @param array<string, mixed>|null $expected
   *   The expected annotations, or NULL when the setting is absent.
   */
  #[DataProvider('dataProviderAnnotations')]
  public function testAnnotations(mixed $altered, ?array $expected): void {
    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->expects($this->never())->method('get');

    $settings = $this->alteredSettings($altered, $logger_factory);

    $this->assertSame($expected !== NULL, array_key_exists('annotations', $settings));
    $this->assertSame($expected, $settings['annotations'] ?? NULL);
  }

  /**
   * Tests that annotations that JSON can't hold are left out and logged.
   *
   * @param mixed $label
   *   The label of an annotation.
   * @param string $error
   *   The expected JSON error.
   */
  #[DataProvider('dataProviderInvalidJsonAnnotations')]
  public function testInvalidJsonAnnotations(mixed $label, string $error): void {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger->expects($this->once())->method('warning')->with($this->stringContains('cannot be encoded as JSON'), ['@error' => $error]);

    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->expects($this->once())->method('get')->with('drexus')->willReturn($logger);

    $settings = $this->alteredSettings(['nodes' => [['id' => 'valid'], ['id' => 'broken', 'label' => $label]]], $logger_factory);

    $this->assertSame(['config' => self::MODEL, 'title' => 'My site', 'installCommand' => 'drexus:install-library'], $settings);
  }

  /**
   * Provides data for testing the annotations that JSON can't hold.
   */
  public static function dataProviderInvalidJsonAnnotations(): array {
    // The label is the 6th level of drupalSettings, so an array of 508 levels
    // ends 1 level over the limit of 512.
    $deep = static::nestedArray(508);

    return [
      'invalid UTF-8' => [substr('Café', 0, 4), 'Malformed UTF-8 characters, possibly incorrectly encoded'],
      'not a number' => [NAN, 'Inf and NaN cannot be JSON encoded'],
      'infinity' => [INF, 'Inf and NaN cannot be JSON encoded'],
      'nested too deep' => [$deep, 'Maximum stack depth exceeded'],
    ];
  }

  /**
   * Returns the page settings for what the alter hook leaves in the array.
   *
   * @param mixed $altered
   *   The annotations after the alter hook.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   *
   * @return array<string, mixed>
   *   The settings.
   */
  protected function alteredSettings(mixed $altered, LoggerChannelFactoryInterface $logger_factory): array {
    $module_handler = $this->createMock(ModuleHandlerInterface::class);
    $module_handler->expects($this->once())->method('alter')->willReturnCallback(function (string $type, mixed &$data) use ($altered): void {
      $this->assertSame('drexus_annotations', $type);
      $this->assertSame(['nodes' => [], 'edges' => [], 'computed_fields' => []], $data);
      $data = $altered;
    });

    $this->setUpContainer($module_handler);

    return $this->controller($this->mockStorage(self::MODEL), logger_factory: $logger_factory)->diagram(new Request())['diagram']['#attached']['drupalSettings']['drexus'];
  }

  /**
   * Provides data for testing the annotations.
   */
  public static function dataProviderAnnotations(): array {
    $api = ['id' => 'api', 'kind' => 'api'];
    $event = ['id' => 'event', 'kind' => 'event'];
    $edge = ['from' => 'event', 'to' => 'api'];
    $field = ['name' => 'duration'];

    return [
      'unchanged' => [['nodes' => [], 'edges' => [], 'computed_fields' => []], NULL],
      'emptied' => [[], NULL],
      'replaced with an object' => [new \stdClass(), NULL],
      'replaced with a string' => ['broken', NULL],
      'replaced with NULL' => [NULL, NULL],
      'every key' => [
        ['nodes' => [$api], 'edges' => [$edge], 'computed_fields' => ['node.article' => [$field]]],
        ['nodes' => [$api], 'edges' => [$edge], 'computed_fields' => ['node.article' => [$field]]],
      ],
      'empty keys are left out' => [['nodes' => [$api], 'edges' => [], 'computed_fields' => ['node.article' => []]], ['nodes' => [$api]]],
      'title and unknown keys are left out' => [['title' => 'Overlay', 'other' => ['a'], 'nodes' => [$api]], ['nodes' => [$api]]],
      'only a title' => [['title' => 'Overlay'], NULL],
      'lists with gaps and string keys' => [
        ['nodes' => [1 => $api, 'event' => $event], 'edges' => [3 => $edge], 'computed_fields' => ['node.article' => [2 => $field]]],
        ['nodes' => [$api, $event], 'edges' => [$edge], 'computed_fields' => ['node.article' => [$field]]],
      ],
      'values that are not lists' => [['nodes' => 'broken', 'edges' => NULL, 'computed_fields' => 'broken'], NULL],
      'computed fields that are not a list' => [['computed_fields' => ['node.article' => 'broken', 'node.page' => [$field]]], ['computed_fields' => ['node.page' => [$field]]]],
    ];
  }

  /**
   * Sets a container with the services that the base controller looks up.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface|null $module_handler
   *   The module handler, or NULL for one with no hook implementations.
   */
  protected function setUpContainer(?ModuleHandlerInterface $module_handler = NULL): void {
    $container = new ContainerBuilder();
    $container->set('current_user', $this->createMock(AccountInterface::class));
    $container->set('config.factory', $this->getConfigFactoryStub(['system.site' => ['name' => 'My site']]));
    $container->set('module_handler', $module_handler ?? $this->createMock(ModuleHandlerInterface::class));
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);
  }

  /**
   * Returns a theme manager whose active theme has the given name and bases.
   *
   * @param string $name
   *   The machine name of the active theme.
   * @param string[] $base_themes
   *   The base themes of the active theme, from the nearest parent.
   */
  protected function mockThemeManager(string $name, array $base_themes = []): ThemeManagerInterface {
    $extensions = array_fill_keys($base_themes, $this->createMock(Extension::class));

    $theme_manager = $this->createMock(ThemeManagerInterface::class);
    $theme_manager->method('getActiveTheme')->willReturn(new ActiveTheme(['name' => $name, 'base_theme_extensions' => $extensions]));

    return $theme_manager;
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
      'field storages only' => [['field.storage.comment.comment_body' => ['type' => 'text_long']], []],
      'fields and storages only' => [['field.storage.node.field_tags' => $storage, 'field.field.node.article.field_tags' => $field], []],
      'missing nested keys stay absent' => [
        ['node.type.article' => $article, 'field.field.node.article.field_body' => ['label' => 'Body', 'settings' => []]],
        ['node.type.article' => $article, 'field.field.node.article.field_body' => ['label' => 'Body']],
      ],
      'settings that are not an array' => [
        ['node.type.article' => $article, 'field.storage.node.field_body' => ['type' => 'string', 'settings' => 'broken']],
        ['node.type.article' => $article, 'field.storage.node.field_body' => ['type' => 'string']],
      ],
      'empty values are kept' => [
        ['node.type.article' => $article, 'field.field.node.article.field_body' => ['default_value' => [], 'description' => '', 'required' => FALSE, 'translatable' => NULL]],
        ['node.type.article' => $article, 'field.field.node.article.field_body' => ['description' => '', 'required' => FALSE, 'translatable' => NULL, 'default_value' => []]],
      ],
    ];
  }

}
