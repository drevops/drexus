<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Functional;

use Drupal\block_content\Entity\BlockContentType;
use Drupal\media\Entity\MediaType;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests access to the content model diagram page.
 */
#[Group('drexus')]
#[RunTestsInSeparateProcesses]
class DiagramFunctionalTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block_content', 'drexus', 'field_ui', 'media', 'node', 'taxonomy'];

  /**
   * Tests who can open the diagram page.
   *
   * @param string[]|null $permissions
   *   The permissions of the user who opens the page, or NULL for anonymous.
   * @param int $expected_status
   *   The expected HTTP status code.
   */
  #[DataProvider('dataProviderAccess')]
  public function testAccess(?array $permissions, int $expected_status): void {
    if ($permissions !== NULL) {
      $account = $this->drupalCreateUser($permissions);
      $this->drupalLogin($account);
    }

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->container->get('config.storage.sync')->write('node.type.event', ['name' => 'Event']);

    $this->drupalGet('admin/reports/nexus', ['query' => ['source' => 'sync']]);
    $this->assertSession()->statusCodeEquals($expected_status);
    $this->assertSession()->elementsCount('css', '[data-drexus-diagram]', $expected_status === 200 ? 1 : 0);

    $this->drupalGet('admin/reports/nexus/node/article');
    $this->assertSession()->statusCodeEquals($expected_status);
    $this->assertSession()->elementsCount('css', '[data-drexus-diagram]', $expected_status === 200 ? 1 : 0);

    $this->drupalGet('admin/reports/nexus/node/missing');
    $this->assertSession()->statusCodeEquals($expected_status === 200 ? 404 : $expected_status);

    $this->drupalGet('admin/reports/nexus');

    $this->assertSession()->statusCodeEquals($expected_status);

    if ($expected_status !== 200) {
      $this->assertSession()->elementNotExists('css', '[data-drexus-diagram]');

      return;
    }

    $this->assertSession()->elementExists('css', 'div.drexus-diagram[data-drexus-diagram]');
    $this->assertSession()->responseContains('libraries/nexus/dist/nexus.js');
  }

  /**
   * Provides data for testing access to the diagram page.
   */
  public static function dataProviderAccess(): array {
    return [
      'anonymous' => [NULL, 403],
      'authenticated without the permission' => [['access administration pages'], 403],
      'with the permission' => [['view nexus content model'], 200],
    ];
  }

  /**
   * Tests that the page hands the site's content types to Nexus.
   */
  public function testSettings(): void {
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);

    $account = $this->drupalCreateUser(['view nexus content model']);
    $this->drupalLogin($account);

    $this->drupalGet('admin/reports/nexus');

    $settings = $this->getDrupalSettings();
    $this->assertSame('Article', $settings['drexus']['config']['node.type.article']['name']);
    $this->assertArrayNotHasKey('uuid', $settings['drexus']['config']['node.type.article']);
    $this->assertArrayNotHasKey('system.site', $settings['drexus']['config']);
    // Stark is not a supported admin theme, so Nexus picks its own theme.
    $this->assertArrayNotHasKey('darkModeClasses', $settings['drexus']);
  }

  /**
   * Tests switching between the config sources.
   */
  public function testSourceSwitch(): void {
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalLogin($this->drupalCreateUser(['view nexus content model']));

    $this->drupalGet('admin/reports/nexus');
    $this->assertSession()->elementTextEquals('css', '.drexus-source a[aria-current="page"]', 'Active');
    $this->assertSession()->pageTextContains('This is the active config');

    $this->clickLink('Sync');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementTextEquals('css', '.drexus-source a[aria-current="page"]', 'Sync');
    $this->assertSession()->pageTextContains('has no content model config');
    $this->assertSession()->elementNotExists('css', '[data-drexus-diagram]');
    $this->assertSession()->responseNotContains('libraries/nexus/dist/nexus.js');

    $this->container->get('config.storage.sync')->write('node.type.event', ['uuid' => 'a1b2', 'name' => 'Event']);
    $this->getSession()->reload();
    $this->assertSession()->pageTextContains('not the live content model');
    $sync_settings = $this->getDrupalSettings();
    $this->assertSame(['node.type.event' => ['name' => 'Event']], $sync_settings['drexus']['config']);

    $this->clickLink('Active');
    $this->assertSession()->pageTextNotContains('not the live content model');
    $active_settings = $this->getDrupalSettings();
    $this->assertSame('Article', $active_settings['drexus']['config']['node.type.article']['name']);

    $this->drupalGet('admin/reports/nexus', ['query' => ['source' => ['sync']]]);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('This is the active config');
  }

  /**
   * Tests the page for 1 bundle.
   */
  public function testBundleDiagram(): void {
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article <em>one</em>']);
    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);
    $this->container->get('config.storage.sync')->write('node.type.article', ['name' => 'Pending article']);
    $this->drupalLogin($this->drupalCreateUser(['view nexus content model']));

    $this->drupalGet('admin/reports/nexus/node/article');
    $this->assertSession()->pageTextContains('Content model: Article <em>one</em>');
    $this->assertSession()->pageTextContains('This diagram shows Article <em>one</em> (content type) and the bundles up to 1 reference away from it.');
    $this->assertSession()->pageTextContains('This is the active config');
    $this->assertSession()->elementTextEquals('css', '.drexus-depth a[aria-current="page"]', '1 reference');
    $config = $this->getDrupalSettings()['drexus']['config'];
    $this->assertArrayHasKey('node.type.article', $config);
    $this->assertArrayNotHasKey('node.type.page', $config);

    $this->clickLink('2 references');
    $this->assertSession()->addressEquals('admin/reports/nexus/node/article?depth=2');
    $this->assertSession()->pageTextContains('up to 2 references away');

    $this->clickLink('Sync');
    $this->assertSession()->addressEquals('admin/reports/nexus/node/article?depth=2&source=sync');
    $this->assertSession()->pageTextContains('Content model: Pending article');
    $this->assertSession()->pageTextContains('not the live content model');

    $this->clickLink('Show the full diagram');
    $this->assertSession()->addressEquals('admin/reports/nexus?source=sync');

    $this->drupalGet('admin/reports/nexus/node/page');
    $this->clickLink('Sync');
    $this->assertSession()->addressEquals('admin/reports/nexus?source=sync');
    $this->assertSession()->statusCodeEquals(200);

    foreach (['node/missing', 'user/user', 'node/article?depth=4', 'node/article?depth[]=1', 'node/page?source=sync'] as $path) {
      $this->drupalGet($this->getAbsoluteUrl('/admin/reports/nexus/' . $path));
      $this->assertSession()->statusCodeEquals(404);
    }
  }

  /**
   * Tests the operation that links each bundle to its diagram.
   */
  public function testOperation(): void {
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    MediaType::create(['id' => 'document', 'label' => 'Document', 'source' => 'file'])->save();
    BlockContentType::create(['id' => 'basic', 'label' => 'Basic'])->save();

    $lists = [
      'admin/structure/types' => ['node/article', 'Article (content type)'],
      'admin/structure/taxonomy' => ['taxonomy_term/tags', 'Tags (vocabulary)'],
      'admin/structure/media' => ['media/document', 'Document (media type)'],
      'admin/structure/block-content' => ['block_content/basic', 'Basic (block type)'],
    ];
    $permissions = ['administer content types', 'administer taxonomy', 'administer media types', 'administer block types'];

    // The first user fills the caches, so the second one shows whether they
    // vary by permission.
    foreach ([TRUE, FALSE] as $permitted) {
      $this->drupalLogin($this->drupalCreateUser($permitted ? [...$permissions, 'view nexus content model'] : $permissions));

      foreach ($lists as $list => [$path, $text]) {
        $this->drupalGet($list);
        $this->assertSession()->statusCodeEquals(200);
        $this->assertSession()->linkExists('Edit');

        if (!$permitted) {
          $this->assertSession()->linkByHrefNotExists('/admin/reports/nexus');

          continue;
        }

        $this->clickLink('Content model');
        $this->assertSession()->statusCodeEquals(200);
        $this->assertSession()->addressEquals('admin/reports/nexus/' . $path);
        $this->assertSession()->pageTextContains($text);
      }
    }
  }

  /**
   * Tests that the page is listed under Reports.
   */
  public function testMenuLink(): void {
    $account = $this->drupalCreateUser(['access administration pages', 'access site reports', 'view nexus content model']);
    $this->drupalLogin($account);

    $this->drupalGet('admin/reports');

    $this->assertSession()->linkExists('Content model');
    $this->assertSession()->linkByHrefExists('/admin/reports/nexus');
  }

}
