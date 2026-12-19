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
  protected static $modules = ['drexus', 'field', 'node', 'system', 'taxonomy', 'text', 'user'];

  /**
   * Tests that the page hands Nexus the content model config only.
   */
  public function testDiagramConfig(): void {
    $this->installEntitySchema('node');

    $this->config('system.site')->set('name', 'Drexus test site')->save();

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    FieldStorageConfig::create(['field_name' => 'field_body', 'entity_type' => 'node', 'type' => 'text_long'])->save();
    FieldConfig::create(['field_name' => 'field_body', 'entity_type' => 'node', 'bundle' => 'article', 'label' => 'Body'])->save();

    $build = $this->container->get('class_resolver')->getInstanceFromDefinition(DiagramController::class)->diagram();

    $settings = $build['#attached']['drupalSettings']['drexus'];
    $this->assertSame('Drexus test site', $settings['title']);

    $config = $settings['config'];
    $expected_names = ['node.type.article', 'taxonomy.vocabulary.tags', 'field.storage.node.field_body', 'field.field.node.article.field_body'];
    $this->assertSame($expected_names, array_values(array_intersect(array_keys($config), $expected_names)));
    $this->assertSame('Article', $config['node.type.article']['name']);
    $this->assertSame('Tags', $config['taxonomy.vocabulary.tags']['name']);
    $this->assertSame('text_long', $config['field.storage.node.field_body']['type']);
    $this->assertSame('Body', $config['field.field.node.article.field_body']['label']);

    $unexpected_names = preg_grep('/^(node\.type|taxonomy\.vocabulary|media\.type|paragraphs\.paragraphs_type|block_content\.type|field\.storage|field\.field)\./', array_keys($config), PREG_GREP_INVERT);
    $this->assertSame([], $unexpected_names);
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
