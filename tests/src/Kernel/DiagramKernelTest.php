<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Kernel;

use Drupal\Core\Site\Settings;
use Drupal\drexus\Controller\DiagramController;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Vocabulary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tests the content model diagram against the config of a site.
 */
#[Group('drexus')]
#[RunTestsInSeparateProcesses]
class DiagramKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['content_translation', 'drexus', 'field', 'language', 'menu_ui', 'node', 'system', 'taxonomy', 'text', 'user'];

  /**
   * Tests that the page hands Nexus only the config that it reads.
   */
  public function testDiagramConfig(): void {
    $this->installEntitySchema('node');

    $this->config('system.site')->set('name', 'Drexus test site')->save();

    $node_type = NodeType::create(['type' => 'article', 'name' => 'Article', 'description' => 'News.']);
    $node_type->setThirdPartySetting('menu_ui', 'available_menus', ['main']);
    $node_type->setThirdPartySetting('menu_ui', 'parent', 'main:');
    $node_type->save();
    $this->config('node.type.article')->set('_core', ['default_config_hash' => 'hash'])->save();

    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags', 'description' => 'Topics.'])->save();

    FieldStorageConfig::create(['field_name' => 'field_tags', 'entity_type' => 'node', 'type' => 'entity_reference', 'settings' => ['target_type' => 'taxonomy_term']])->save();
    $field = FieldConfig::create([
      'field_name' => 'field_tags',
      'entity_type' => 'node',
      'bundle' => 'article',
      'label' => 'Tags',
      'description' => 'Pick tags.',
      'settings' => ['handler' => 'default', 'handler_settings' => ['target_bundles' => ['tags' => 'tags']]],
    ]);
    $field->setThirdPartySetting('content_translation', 'translation_sync', ['target_id' => 'target_id']);
    $field->save();

    $stored_field = $this->config('field.field.node.article.field_tags')->getRawData();
    $this->assertArrayHasKey('uuid', $stored_field);
    $this->assertArrayHasKey('dependencies', $stored_field);
    $this->assertArrayHasKey('third_party_settings', $stored_field);

    $build = $this->build();

    $settings = $build['diagram']['#attached']['drupalSettings']['drexus'];
    $this->assertArrayNotHasKey('annotations', $settings);
    $this->assertSame('Drexus test site', $settings['title']);
    $this->assertSame([
      'node.type.article' => ['name' => 'Article', 'description' => 'News.'],
      'taxonomy.vocabulary.tags' => ['name' => 'Tags', 'description' => 'Topics.'],
      'field.storage.node.field_tags' => [
        'entity_type' => 'node',
        'field_name' => 'field_tags',
        'type' => 'entity_reference',
        'cardinality' => 1,
        'settings' => ['target_type' => 'taxonomy_term'],
      ],
      'field.field.node.article.field_tags' => [
        'entity_type' => 'node',
        'bundle' => 'article',
        'field_name' => 'field_tags',
        'field_type' => 'entity_reference',
        'label' => 'Tags',
        'description' => 'Pick tags.',
        'required' => FALSE,
        'translatable' => TRUE,
        'default_value' => [],
        'settings' => ['handler_settings' => ['target_bundles' => ['tags' => 'tags']]],
      ],
    ], $settings['config']);
  }

  /**
   * Tests that each source draws its own config.
   */
  public function testSources(): void {
    $this->enableModules(['drexus_test']);
    $this->config('system.site')->set('name', 'Drexus & test site')->save();
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    $sync = $this->container->get('config.storage.sync');
    $sync->write('node.type.event', ['uuid' => 'a1b2', 'type' => 'event', 'name' => 'Event', 'description' => 'Pending.', 'third_party_settings' => ['menu_ui' => ['parent' => 'main:']]]);
    $sync->write('system.site', ['name' => 'Pending site', 'mail' => 'admin@example.com']);
    $sync->createCollection('language.fr')->write('node.type.event', ['name' => 'Translated event']);
    $sync->createCollection('language.fr')->write('node.type.page', ['name' => 'Page']);

    $active_build = $this->build();
    $active_settings = $active_build['diagram']['#attached']['drupalSettings']['drexus'];
    $this->assertSame(['node.type.article'], array_keys($active_settings['config']));
    $this->assertSame('Drexus & test site', $active_settings['title']);

    $sync_build = $this->build('sync');
    $sync_settings = $sync_build['diagram']['#attached']['drupalSettings']['drexus'];
    $this->assertSame(['node.type.event' => ['name' => 'Event', 'description' => 'Pending.']], $sync_settings['config']);
    $this->assertSame('Sync: Drexus & test site', $sync_settings['title']);
    $this->assertSame($active_settings['annotations'], $sync_settings['annotations']);

    $active_html = (string) $this->container->get('renderer')->renderInIsolation($active_build);
    $this->assertStringContainsString('This is the active config', $active_html);
    $this->assertStringNotContainsString('not the live content model', $active_html);

    $sync_html = (string) $this->container->get('renderer')->renderInIsolation($sync_build);
    $this->assertStringContainsString('not the live content model', $sync_html);
    $this->assertStringNotContainsString('This is the active config', $sync_html);
  }

  /**
   * Tests a site with no content model config.
   */
  public function testEmptyActiveConfig(): void {
    $this->assertProblem('The site has no content model config.', NULL);
  }

  /**
   * Tests that field storages with no bundle count as no content model.
   */
  public function testFieldStoragesOnly(): void {
    $data = ['entity_type' => 'comment', 'field_name' => 'comment_body', 'type' => 'text_long'];
    $this->container->get('config.storage')->write('field.storage.comment.comment_body', $data);
    $this->container->get('config.storage.sync')->write('field.storage.comment.comment_body', $data);

    $this->assertProblem('The site has no content model config.', NULL);
    $this->assertProblem('The config sync directory is missing, cannot be read or has no content model config.');
  }

  /**
   * Tests an active config object with a value that JSON can't hold.
   *
   * @param mixed $value
   *   The name of the content type.
   */
  #[DataProvider('dataProviderActiveProblems')]
  public function testActiveProblems(mixed $value): void {
    $this->container->get('config.storage')->write('node.type.page', ['type' => 'page', 'name' => $value]);

    $this->assertProblem('The config object node.type.page in the active config is empty or could not be read', NULL);
  }

  /**
   * Provides data for testing a broken object in the active config.
   */
  public static function dataProviderActiveProblems(): array {
    return [
      'invalid UTF-8' => ["Caf\xC3"],
      'not a number' => [NAN],
    ];
  }

  /**
   * Tests a sync directory with no content model that can be drawn.
   *
   * @param array<string, string>|null $files
   *   The content of each file, keyed by file name, or NULL for a sync
   *   directory that does not exist.
   * @param string $expected
   *   The text expected on the page.
   */
  #[DataProvider('dataProviderSyncProblems')]
  public function testSyncProblems(?array $files, string $expected): void {
    $directory = Settings::get('config_sync_directory');

    $this->assertDirectoryExists($directory);

    if ($files === NULL) {
      rmdir($directory);
    }

    foreach ($files ?? [] as $name => $content) {
      file_put_contents($directory . '/' . $name, $content);
    }

    $this->assertProblem($expected);
  }

  /**
   * Provides data for testing a sync directory with no model to draw.
   */
  public static function dataProviderSyncProblems(): array {
    $empty = 'The config sync directory is missing, cannot be read or has no content model config.';
    $broken = 'The file node.type.page.yml in the config sync directory is empty or could not be read';
    $article = ['node.type.article.yml' => "name: Article\n"];

    return [
      'missing directory' => [NULL, $empty],
      'empty directory' => [[], $empty],
      'no content model config' => [['system.site.yml' => "name: Site\n"], $empty],
      'malformed YAML' => [$article + ['node.type.page.yml' => "name: [Page\n"], $broken],
      'text only' => [$article + ['node.type.page.yml' => "Page\n"], $broken],
      'empty file' => [$article + ['node.type.page.yml' => ''], $broken],
      'invalid UTF-8' => [$article + ['node.type.page.yml' => "name: Caf\xC3\n"], $broken],
      'value that JSON cannot hold' => [$article + ['node.type.page.yml' => "name: .nan\n"], $broken],
    ];
  }

  /**
   * Tests that a sync directory that can't be opened causes no PHP warning.
   */
  public function testUnreadableSyncDirectory(): void {
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    $this->container->get('config.storage.sync')->write('node.type.article', ['name' => 'Article']);

    // The directory is on a virtual file system, which applies the mode to
    // every system user.
    chmod(Settings::get('config_sync_directory'), 0000);

    $warnings = [];
    set_error_handler(function (int $level, string $message) use (&$warnings): bool {
      $warnings[] = $message;

      return TRUE;
    }, E_WARNING);

    try {
      $active = $this->bundleBuild('node', 'article');
      $sync = $this->bundleBuild('node', 'article', ['source' => 'sync']);
      $full = $this->build('sync');
    }
    finally {
      restore_error_handler();
    }

    $this->assertSame([], $warnings);
    $this->assertArrayHasKey('diagram', $active);
    $this->assertSame('drexus.diagram', $active['switch']['links']['#links']['sync']['url']->getRouteName());

    foreach ([$sync, $full] as $build) {
      $this->assertArrayNotHasKey('diagram', $build);
      $this->assertStringContainsString('The config sync directory could not be read.', (string) $build['source']['#message_list']['error'][0]);
    }
  }

  /**
   * Tests a sync directory with a malformed extension list.
   */
  public function testMalformedExtensionList(): void {
    $directory = Settings::get('config_sync_directory');
    file_put_contents($directory . '/node.type.article.yml', "name: Article\n");
    file_put_contents($directory . '/core.extension.yml', "module: [\n");

    // Only core versions with this factory read the extension list to build the
    // sync storage.
    if (class_exists('Drupal\Core\Config\SyncFactory')) {
      $this->assertProblem('The config sync directory could not be read.');

      return;
    }

    $settings = $this->build('sync')['diagram']['#attached']['drupalSettings']['drexus'];
    $this->assertSame(['node.type.article' => ['name' => 'Article']], $settings['config']);
  }

  /**
   * Tests a site that does not define its sync directory.
   */
  public function testUndefinedSyncDirectory(): void {
    $settings = Settings::getAll();
    unset($settings['config_sync_directory']);
    new Settings($settings);
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    $this->assertArrayHasKey('diagram', $this->build());
    $this->assertProblem('The site has no config sync directory.');
  }

  /**
   * Asserts that the page shows a message only.
   *
   * @param string $expected
   *   The HTML expected on the page.
   * @param string|null $source
   *   The value of the source parameter, or NULL for no parameter.
   */
  protected function assertProblem(string $expected, ?string $source = 'sync'): void {
    $build = $this->build($source);

    $this->assertArrayNotHasKey('diagram', $build);

    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString($expected, $html);
    $this->assertStringNotContainsString('data-drexus-diagram', $html);
    $this->assertStringNotContainsString(Settings::get('config_sync_directory', 'config/sync'), $html);
  }

  /**
   * Returns the render array of the page.
   *
   * @param string|null $source
   *   The value of the source parameter, or NULL for no parameter.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function build(?string $source = NULL): array {
    $request = new Request($source === NULL ? [] : ['source' => $source]);

    return $this->container->get('class_resolver')->getInstanceFromDefinition(DiagramController::class)->diagram($request);
  }

  /**
   * Tests that the page for 1 bundle holds only the config in reach.
   */
  public function testBundleDiagramConfig(): void {
    $this->installEntitySchema('node');

    foreach (['article', 'page', 'event', 'venue', 'orphan'] as $type) {
      NodeType::create(['type' => $type, 'name' => ucfirst($type)])->save();
    }

    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();

    // Article, page and event form a cycle, and venue is 1 more step away.
    $this->createReference('article', 'field_page', 'node', ['page' => 'page']);
    $this->createReference('page', 'field_event', 'node', ['event' => 'event']);
    $this->createReference('event', 'field_article', 'node', ['article' => 'article']);
    $this->createReference('event', 'field_venue', 'node', ['venue' => 'venue']);
    $this->createReference('article', 'field_topic', 'taxonomy_term', NULL);

    $this->assertSame([
      'field.field.node.article.field_page',
      'field.field.node.article.field_topic',
      'field.field.node.event.field_article',
      'field.field.node.event.field_venue',
      'field.field.node.page.field_event',
      'field.storage.node.field_article',
      'field.storage.node.field_event',
      'field.storage.node.field_page',
      'field.storage.node.field_topic',
      'field.storage.node.field_venue',
      'node.type.article',
      'node.type.event',
      'node.type.page',
    ], $this->bundleConfigNames('node', 'article'));

    // Venue is past the depth, and the field of event keeps it as its target.
    $settings = $this->bundleBuild('node', 'article')['diagram']['#attached']['drupalSettings']['drexus'];
    $this->assertSame(['venue' => 'venue'], $settings['config']['field.field.node.event.field_venue']['settings']['handler_settings']['target_bundles']);

    $deeper = $this->bundleConfigNames('node', 'article', ['depth' => '3']);
    $this->assertContains('node.type.venue', $deeper);
    $this->assertNotContains('node.type.orphan', $deeper);
    $this->assertNotContains('taxonomy.vocabulary.tags', $deeper);

    $this->assertSame(['node.type.orphan'], $this->bundleConfigNames('node', 'orphan', ['depth' => '3']));
    $this->assertSame(['taxonomy.vocabulary.tags'], $this->bundleConfigNames('taxonomy_term', 'tags', ['depth' => '3']));
  }

  /**
   * Tests a negated selection in the config that Paragraphs exports.
   */
  public function testBundleDiagramNegatedSelection(): void {
    $sync = $this->container->get('config.storage.sync');
    $sync->write('node.type.page', ['type' => 'page', 'name' => 'Page']);

    foreach (['quote', 'text', 'video'] as $type) {
      $sync->write('paragraphs.paragraphs_type.' . $type, ['id' => $type, 'label' => ucfirst($type)]);
    }

    $sync->write('field.storage.node.field_parts', ['entity_type' => 'node', 'field_name' => 'field_parts', 'type' => 'entity_reference_revisions', 'cardinality' => -1, 'settings' => ['target_type' => 'paragraph']]);
    $sync->write('field.field.node.page.field_parts', [
      'entity_type' => 'node',
      'bundle' => 'page',
      'field_name' => 'field_parts',
      'field_type' => 'entity_reference_revisions',
      'settings' => [
        'handler' => 'default:paragraph',
        'handler_settings' => [
          'target_bundles' => ['quote' => 'quote'],
          'negate' => 1,
          'target_bundles_drag_drop' => ['quote' => ['weight' => 0, 'enabled' => TRUE], 'text' => ['weight' => 1, 'enabled' => FALSE]],
        ],
      ],
    ]);

    $from_text = $this->bundleBuild('paragraph', 'text', ['source' => 'sync'])['diagram']['#attached']['drupalSettings']['drexus'];
    $this->assertEqualsCanonicalizing(['paragraphs.paragraphs_type.text', 'node.type.page', 'field.storage.node.field_parts', 'field.field.node.page.field_parts'], array_keys($from_text['config']));
    // Nexus would take the paragraph types on the page for the whole list, so
    // it gets the resolved one.
    $this->assertSame(['target_bundles' => ['text' => 'text', 'video' => 'video'], 'negate' => FALSE], $from_text['config']['field.field.node.page.field_parts']['settings']['handler_settings']);

    $this->assertSame(['paragraphs.paragraphs_type.quote'], $this->bundleConfigNames('paragraph', 'quote', ['source' => 'sync', 'depth' => '3']));
    $this->assertContains('paragraphs.paragraphs_type.video', $this->bundleConfigNames('node', 'page', ['source' => 'sync']));
  }

  /**
   * Tests that a bundle is looked up in the selected source.
   */
  public function testBundleDiagramNotFound(): void {
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    $this->container->get('config.storage.sync')->write('node.type.event', ['name' => 'Event']);

    $this->assertSame(['node.type.article'], $this->bundleConfigNames('node', 'article'));
    $this->assertSame(['node.type.event'], $this->bundleConfigNames('node', 'event', ['source' => 'sync']));

    foreach ([['node', 'event', []], ['node', 'article', ['source' => 'sync']], ['node', '../event', []], ['user', 'user', []]] as [$entity_type, $bundle, $query]) {
      try {
        $this->bundleBuild($entity_type, $bundle, $query);
        $this->fail(sprintf('The page for %s %s is not found.', $entity_type, $bundle));
      }
      catch (NotFoundHttpException) {
        // The next bundle is checked too.
      }
    }
  }

  /**
   * Tests the page for 1 bundle when another config object is broken.
   */
  public function testBundleDiagramOfBrokenConfig(): void {
    $storage = $this->container->get('config.storage');
    $storage->write('node.type.article', ['type' => 'article', 'name' => 'Article']);
    $storage->write('node.type.page', ['type' => 'page', 'name' => NAN]);

    $build = $this->bundleBuild('node', 'article');

    $this->assertArrayNotHasKey('diagram', $build);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('The config object node.type.page in the active config is empty or could not be read', $html);
    $this->assertStringContainsString('Show the full diagram', $html);
  }

  /**
   * Creates a reference field on a content type.
   *
   * @param string $bundle
   *   The content type.
   * @param string $field_name
   *   The field name.
   * @param string $target_type
   *   The entity type that the field references.
   * @param array<string, string>|null $target_bundles
   *   The bundles that the field references, or NULL for any bundle.
   */
  protected function createReference(string $bundle, string $field_name, string $target_type, ?array $target_bundles): void {
    FieldStorageConfig::create(['field_name' => $field_name, 'entity_type' => 'node', 'type' => 'entity_reference', 'settings' => ['target_type' => $target_type]])->save();
    FieldConfig::create(['field_name' => $field_name, 'entity_type' => 'node', 'bundle' => $bundle, 'settings' => ['handler' => 'default', 'handler_settings' => ['target_bundles' => $target_bundles]]])->save();
  }

  /**
   * Returns the render array of the page for 1 bundle.
   *
   * @param string $entity_type
   *   The entity type.
   * @param string $bundle
   *   The bundle.
   * @param array<string, string> $query
   *   The query parameters.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function bundleBuild(string $entity_type, string $bundle, array $query = []): array {
    return $this->container->get('class_resolver')->getInstanceFromDefinition(DiagramController::class)->bundleDiagram(new Request($query), $entity_type, $bundle);
  }

  /**
   * Returns the sorted names of the config on the page for 1 bundle.
   *
   * @param string $entity_type
   *   The entity type.
   * @param string $bundle
   *   The bundle.
   * @param array<string, string> $query
   *   The query parameters.
   *
   * @return string[]
   *   The config names.
   */
  protected function bundleConfigNames(string $entity_type, string $bundle, array $query = []): array {
    $settings = $this->bundleBuild($entity_type, $bundle, $query)['diagram']['#attached']['drupalSettings']['drexus'];
    $names = array_map(strval(...), array_keys($settings['config']));
    sort($names);

    return $names;
  }

  /**
   * Tests that a module adds annotations through the alter hook.
   */
  public function testAnnotationsAlterHook(): void {
    $this->enableModules(['drexus_test']);
    $this->config('system.site')->set('name', 'Drexus test site')->save();
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    $build = $this->build();

    $settings = $build['diagram']['#attached']['drupalSettings']['drexus'];
    $this->assertSame('Drexus test site', $settings['title']);
    $this->assertSame([
      'nodes' => [
        ['id' => 'drexus_test_article_published', 'kind' => 'event', 'label' => 'Article published', 'attach' => 'node.article'],
        ['id' => 'drexus_test_newsletter_api', 'kind' => 'api', 'label' => 'Newsletter API', 'method' => 'POST'],
        ['id' => 'drexus_test_note', 'kind' => 'note', 'note' => 'Sent **daily** <img src="x" onerror="window.drexusTestInjected = true">'],
      ],
      'edges' => [
        ['from' => 'drexus_test_article_published', 'to' => 'drexus_test_newsletter_api', 'label' => 'notifies'],
      ],
      'computed_fields' => [
        'node.article' => [
          ['name' => 'drexus_test_reading_time', 'label' => 'Reading time'],
        ],
      ],
    ], $settings['annotations']);
  }

  /**
   * Tests that the status report gets the Nexus library requirement.
   */
  public function testRuntimeRequirementsHook(): void {
    $requirements = $this->container->get('module_handler')->invoke('drexus', 'runtime_requirements');

    $this->assertIsArray($requirements);
    $this->assertArrayHasKey('drexus_nexus_library', $requirements);
  }

}
