<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Kernel;

use Drupal\drexus\Controller\DiagramController;
use Drupal\drexus\EditLinks;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the links from the diagram to the edit forms.
 */
#[Group('drexus')]
#[RunTestsInSeparateProcesses]
class EditLinksKernelTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['drexus', 'field', 'field_ui', 'node', 'system', 'taxonomy', 'text', 'user'];

  /**
   * The links of the test content model, as the user who can edit it sees them.
   */
  protected const LINKS = [
    'node.article' => ['url' => '/admin/structure/types/manage/article', 'label' => 'Edit content type'],
    'taxonomy_term.tags' => ['url' => '/admin/structure/taxonomy/manage/tags', 'label' => 'Edit vocabulary'],
    'field:node.article:field_tags' => ['url' => '/admin/structure/types/manage/article/fields/node.article.field_tags', 'label' => 'Edit field settings'],
    'field:user.user:field_bio' => ['url' => '/admin/config/people/accounts/fields/user.user.field_bio', 'label' => 'Edit field settings'],
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['system', 'user']);
    // The first user can access everything.
    $this->createUser();

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    FieldStorageConfig::create(['field_name' => 'field_tags', 'entity_type' => 'node', 'type' => 'entity_reference', 'settings' => ['target_type' => 'taxonomy_term']])->save();
    FieldConfig::create(['field_name' => 'field_tags', 'entity_type' => 'node', 'bundle' => 'article'])->save();
    FieldStorageConfig::create(['field_name' => 'field_bio', 'entity_type' => 'user', 'type' => 'string'])->save();
    FieldConfig::create(['field_name' => 'field_bio', 'entity_type' => 'user', 'bundle' => 'user'])->save();
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Tests that a user gets links only to the forms that they can open.
   *
   * @param string[] $permissions
   *   The permissions of the user.
   * @param string[] $expected
   *   The ids that are expected to have a link.
   */
  #[DataProvider('dataProviderLinks')]
  public function testLinks(array $permissions, array $expected): void {
    $this->setUpCurrentUser(permissions: ['view nexus content model', ...$permissions]);

    $build = $this->controller()->diagram(new Request());
    $settings = $build['diagram']['#attached']['drupalSettings']['drexus'];

    $this->assertEquals(array_intersect_key(self::LINKS, array_flip($expected)), $settings['links'] ?? []);
    $this->assertSame($expected !== [], isset($settings['links']));
  }

  /**
   * Provides data for testing the links.
   */
  public static function dataProviderLinks(): array {
    return [
      'no access' => [[], []],
      'content types only' => [['administer content types'], ['node.article']],
      'fields of content types only' => [['administer node fields'], ['field:node.article:field_tags']],
      'vocabularies only' => [['administer taxonomy'], ['taxonomy_term.tags']],
      'every form' => [['administer content types', 'administer node fields', 'administer taxonomy', 'administer user fields'], array_keys(self::LINKS)],
    ];
  }

  /**
   * Tests which diagrams have links.
   */
  public function testDiagrams(): void {
    $this->setUpCurrentUser(permissions: ['view nexus content model', 'administer content types', 'administer taxonomy']);
    $this->container->get('config.storage.sync')->write('node.type.article', ['name' => 'Article']);
    $sync = new Request(['source' => 'sync']);
    $controller = $this->controller();

    $bundle_settings = $controller->bundleDiagram(new Request(), 'node', 'article')['diagram']['#attached']['drupalSettings']['drexus'];
    $this->assertSame(['node.article'], array_keys($bundle_settings['links']));

    $compare_settings = $controller->diagram(new Request(['source' => 'compare']))['diagram']['#attached']['drupalSettings']['drexus'];
    $this->assertSame(['node.article', 'taxonomy_term.tags'], array_keys($compare_settings['links']));

    // The forms edit the active config, which these diagrams don't show.
    $this->assertArrayNotHasKey('links', $controller->diagram($sync)['diagram']['#attached']['drupalSettings']['drexus']);
    $this->assertArrayNotHasKey('links', $controller->bundleDiagram($sync, 'node', 'article')['diagram']['#attached']['drupalSettings']['drexus']);
  }

  /**
   * Tests config with no form to link to.
   */
  public function testNoForm(): void {
    $this->setUpCurrentUser(permissions: array_merge(...array_column(self::dataProviderLinks(), 0)));
    $links = $this->container->get(EditLinks::class);

    // The config of an uninstalled module, and of deleted entities.
    $this->assertSame([], $links->links(['media.type.image', 'node.type.missing', 'field.field.node.article.field_missing', 'field.storage.node.field_tags']));

    $this->disableModules(['field_ui']);
    $links = $this->container->get(EditLinks::class);
    $this->assertSame(['node.article'], array_keys($links->links(['node.type.article', 'field.field.node.article.field_tags'])));
  }

  /**
   * Returns the controller.
   */
  protected function controller(): DiagramController {
    return $this->container->get('class_resolver')->getInstanceFromDefinition(DiagramController::class);
  }

}
