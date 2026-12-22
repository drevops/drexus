<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Kernel;

use Drupal\drexus\Controller\DiagramController;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Vocabulary;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the content model diagram against the site's active config.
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

    $build = $this->container->get('class_resolver')->getInstanceFromDefinition(DiagramController::class)->diagram();

    $settings = $build['#attached']['drupalSettings']['drexus'];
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
   * Tests that a module adds annotations through the alter hook.
   */
  public function testAnnotationsAlterHook(): void {
    $this->enableModules(['drexus_test']);
    $this->config('system.site')->set('name', 'Drexus test site')->save();

    $build = $this->container->get('class_resolver')->getInstanceFromDefinition(DiagramController::class)->diagram();

    $settings = $build['#attached']['drupalSettings']['drexus'];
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
