<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\FunctionalJavascript;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that Nexus draws the content model in the browser.
 */
#[Group('drexus')]
#[RunTestsInSeparateProcesses]
class DiagramFunctionalJavascriptTest extends DrexusFunctionalJavascriptTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['drexus', 'node'];

  /**
   * Tests that Nexus mounts into the diagram element.
   */
  public function testNexusMounts(): void {
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);

    $account = $this->drupalCreateUser(['view nexus content model']);
    $this->drupalLogin($account);

    $this->drupalGet('admin/reports/nexus');

    // Nexus draws inside a shadow root on the element.
    $this->assertJsCondition('typeof window.Nexus !== "undefined"');
    $this->assertJsCondition('document.querySelector("[data-drexus-diagram]").shadowRoot !== null', 20000);
    $this->createAutoScreenshot();
  }

  /**
   * Tests that Nexus draws the config sync directory.
   */
  public function testSyncSource(): void {
    $this->config('system.site')->set('name', 'Drexus test site')->save();
    $this->container->get('config.storage.sync')->write('node.type.event', ['name' => 'Event']);
    $this->drupalLogin($this->drupalCreateUser(['view nexus content model']));

    $this->drupalGet('admin/reports/nexus');
    $this->clickLink('Sync');

    $this->assertJsCondition('document.querySelector("[data-drexus-diagram]").shadowRoot?.querySelector("#diagram-title")?.value === "Sync: Drexus test site"', 20000);
    $this->assertSession()->pageTextContains('not the live content model');
    $this->createAutoScreenshot();
  }

  /**
   * Tests that Nexus draws the diagram of 1 bundle.
   */
  public function testBundleDiagram(): void {
    $this->config('system.site')->set('name', 'Drexus test site')->save();
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalLogin($this->drupalCreateUser(['view nexus content model']));

    $this->drupalGet('admin/reports/nexus/node/article');

    $this->assertJsCondition('document.querySelector("[data-drexus-diagram]").shadowRoot?.querySelector("#diagram-title")?.value === "Article: Drexus test site"', 20000);
    $this->assertSession()->linkExists('Show the full diagram');
    $this->createAutoScreenshot();
  }

  /**
   * Tests that Nexus reads the resolved targets of a negated field.
   *
   * Nexus draws references on a canvas, so the test reads the table that Nexus
   * lists the fields of the parsed model in.
   */
  public function testBundleDiagramNegatedSelection(): void {
    $sync = $this->container->get('config.storage.sync');
    $sync->write('node.type.page', ['name' => 'Page']);

    foreach (['quote' => 'Quote', 'text' => 'Text', 'video' => 'Video'] as $id => $label) {
      $sync->write('paragraphs.paragraphs_type.' . $id, ['label' => $label]);
    }

    $sync->write('field.storage.node.field_parts', ['entity_type' => 'node', 'field_name' => 'field_parts', 'type' => 'entity_reference_revisions', 'cardinality' => -1, 'settings' => ['target_type' => 'paragraph']]);
    $sync->write('field.field.node.page.field_parts', [
      'entity_type' => 'node',
      'bundle' => 'page',
      'field_name' => 'field_parts',
      'field_type' => 'entity_reference_revisions',
      'label' => 'Parts',
      'settings' => ['handler' => 'default:paragraph', 'handler_settings' => ['target_bundles' => ['quote' => 'quote'], 'negate' => 1]],
    ]);

    $this->drupalLogin($this->drupalCreateUser(['view nexus content model']));

    // Video is past the depth, so only the full model shows that the field
    // references it.
    $this->drupalGet('admin/reports/nexus/paragraph/text', ['query' => ['source' => 'sync']]);

    $root = 'document.querySelector("[data-drexus-diagram]").shadowRoot';
    $this->assertJsCondition($root . '?.querySelector("#diagram-title")?.value.startsWith("Sync: Text")', 20000);
    $this->getSession()->executeScript($root . '.querySelector("#table-toggle").click()');

    $row = '[...' . $root . '.querySelectorAll("#field-table tr")].find((row) => row.querySelector("[data-column=name]")?.textContent.includes("field_parts"))';
    $this->assertJsCondition($row . ' !== undefined');

    $references = $this->getSession()->evaluateScript($row . '.querySelector("[data-column=references]").textContent');
    $this->assertStringContainsString('Text', $references);
    $this->assertStringContainsString('Video', $references);
    $this->assertStringNotContainsString('Quote', $references);
    $this->createAutoScreenshot();
  }

  /**
   * Tests that Nexus marks what a config import would change.
   */
  public function testCompare(): void {
    // The computed field of this module would count as removed if only 1 side
    // had it.
    $this->container->get('module_installer')->install(['drexus_test']);
    $active = $this->container->get('config.storage');
    $sync = $this->container->get('config.storage.sync');
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);

    foreach (['field_changed', 'field_removed'] as $name) {
      $this->createTextField($name);
    }

    foreach (['node.type.', 'field.'] as $prefix) {
      foreach ($active->listAll($prefix) as $name) {
        $sync->write($name, $active->read($name) ?: []);
      }
    }

    $this->drupalLogin($this->drupalCreateUser(['view nexus content model']));
    $this->drupalGet('admin/reports/nexus');
    $this->clickLink('Compare with sync');

    $changes = 'document.querySelector("[data-drexus-diagram]").shadowRoot?.querySelector("#changes")';
    $this->assertJsCondition($changes . '?.querySelector(".changes-empty")?.textContent.startsWith("No changes.")', 20000);

    $changed = $sync->read('field.field.node.article.field_changed');
    $sync->write('field.field.node.article.field_changed', ['label' => 'New label'] + $changed);
    $sync->write('field.field.node.article.field_added', ['field_name' => 'field_added', 'label' => 'Added'] + $changed);
    $sync->write('field.storage.node.field_added', ['field_name' => 'field_added'] + $sync->read('field.storage.node.field_changed'));
    $sync->write('node.type.event', ['name' => 'Event']);
    $sync->delete('field.field.node.article.field_removed');
    $this->getSession()->reload();

    $this->assertJsCondition($changes . '?.querySelector("[data-change-id]") != null', 20000);
    $rows = $this->getSession()->evaluateScript('Object.fromEntries([...' . $changes . '.querySelectorAll("[data-change-id]")].map((row) => [row.dataset.changeId, row.dataset.change]))');
    // Nexus adds base fields to the new content type.
    $rows = array_filter($rows, static fn(string $id): bool => !str_starts_with($id, 'field:node.event:'), ARRAY_FILTER_USE_KEY);
    ksort($rows);
    $this->assertSame([
      'field:node.article:field_added' => 'added',
      'field:node.article:field_changed' => 'changed',
      'field:node.article:field_removed' => 'removed',
      'node.event' => 'added',
    ], $rows);
    $this->assertSame('Compared with Sync directory', $this->getSession()->evaluateScript($changes . '.querySelector(".changes__source").textContent'));
    $this->createAutoScreenshot();
  }

  /**
   * Tests that the Inspector links a bundle and a field to their forms.
   */
  public function testEditLinks(): void {
    $this->container->get('module_installer')->install(['field_ui']);
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->createTextField('field_subtitle');
    $this->drupalLogin($this->drupalCreateUser(['view nexus content model', 'administer content types', 'administer node fields']));

    $this->drupalGet('admin/reports/nexus');
    $this->waitForNode('node.article');

    $root = 'document.querySelector("[data-drexus-diagram]").shadowRoot';
    $link = $root . '.querySelector("#inspector [data-host-link]")';
    $this->getSession()->executeScript($root . '.querySelector("#mode-build").click()');

    $expected = [
      'node.article' => ['Edit content type', '/admin/structure/types/manage/article'],
      'field:node.article:field_subtitle' => ['Edit field settings', '/admin/structure/types/manage/article/fields/node.article.field_subtitle'],
    ];

    foreach ($expected as $id => [$label, $path]) {
      $this->getSession()->executeScript(sprintf('window.__nexus.cy.getElementById("%s").emit("tap")', $id));
      $this->assertJsCondition(sprintf('%s?.textContent.trim() === "%s"', $link, $label));
      $this->assertStringEndsWith($path, $this->getSession()->evaluateScript($link . '.href'));
      $this->createAutoScreenshot();
    }

    $this->drupalGet($path);
    $this->assertSession()->fieldValueEquals('label', 'field_subtitle');
  }

  /**
   * Tests that a saved layout outlives a change of the content model.
   */
  public function testSaveLayout(): void {
    foreach (['article' => 'Article', 'page' => 'Page'] as $type => $name) {
      $this->drupalCreateContentType(['type' => $type, 'name' => $name]);
    }

    $this->drupalLogin($this->drupalCreateUser(['view nexus content model', 'save nexus diagram layout']));
    $this->drupalGet('admin/reports/nexus');
    $this->waitForNode('node.page');

    $this->getSession()->executeScript('window.__nexus.cy.getElementById("node.article").position({ x: -1234, y: 567 })');
    $this->getSession()->getPage()->pressButton('Save layout');
    $this->assertTrue($this->assertSession()->waitForText('The layout of the diagram has been saved.'));
    $this->waitForNode('node.page');
    $saved = $this->positions();
    $this->assertSame(['x' => -1234, 'y' => 567], $saved['node.article']);

    // The model changes after the layout was saved.
    $this->drupalCreateContentType(['type' => 'event', 'name' => 'Event']);
    $this->container->get('entity_type.manager')->getStorage('node_type')->load('page')->delete();
    $this->createTextField('field_new');

    $this->drupalLogin($this->drupalCreateUser(['view nexus content model']));
    $this->drupalGet('admin/reports/nexus');
    $this->waitForNode('node.event');
    $positions = $this->positions();

    $this->assertArrayHasKey('field:node.article:field_new', $positions);
    $this->assertArrayNotHasKey('node.page', $positions);
    $kept = array_intersect_key($saved, $positions);
    $this->assertArrayHasKey('node.article', $kept);
    $this->assertEquals($kept, array_intersect_key($positions, $kept));
    $this->createAutoScreenshot();
  }

  /**
   * Creates a text field on the article content type.
   */
  protected function createTextField(string $name): void {
    FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'node', 'type' => 'string'])->save();
    FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => 'article'])->save();
  }

  /**
   * Waits until Nexus has drawn a node.
   */
  protected function waitForNode(string $id): void {
    $this->assertJsCondition(sprintf('window.__nexus?.cy.getElementById("%s").nonempty()', $id), 20000);
  }

  /**
   * Returns the rounded position of each entity and field on the canvas.
   *
   * @return array<string, array{x: int, y: int}>
   *   The positions, keyed by node id.
   */
  protected function positions(): array {
    $script = 'Object.fromEntries(window.__nexus.cy.nodes("[group=\"entity\"], [group=\"field\"]").map((node) => [node.id(), { x: Math.round(node.position("x")), y: Math.round(node.position("y")) }]))';

    return $this->getSession()->evaluateScript($script);
  }

  /**
   * Tests that Nexus draws the annotations of a module as text.
   */
  public function testAnnotations(): void {
    $this->container->get('module_installer')->install(['drexus_test']);
    $this->config('system.site')->set('name', 'Drexus test site')->save();
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalLogin($this->drupalCreateUser(['view nexus content model']));

    $this->drupalGet('admin/reports/nexus');

    // Nexus draws a Note in the DOM and the other annotations on a canvas.
    $note = 'document.querySelector("[data-drexus-diagram]").shadowRoot?.querySelector("#note-bodies .note-body")';
    $this->assertJsCondition($note . ' != null', 20000);

    $session = $this->getSession();
    $this->assertSame('daily', $session->evaluateScript($note . '.querySelector("strong").textContent'));
    $this->assertStringContainsString('<img src="x"', $session->evaluateScript($note . '.textContent'));
    $this->assertTrue($session->evaluateScript($note . '.querySelector("img") === null'));
    $this->assertTrue($session->evaluateScript('window.drexusTestInjected === undefined'));

    $title = 'document.querySelector("[data-drexus-diagram]").shadowRoot.querySelector("#diagram-title").value';
    $this->assertSame('Drexus test site', $session->evaluateScript($title));
    $this->createAutoScreenshot();
  }

  /**
   * Tests that the diagram follows the dark mode of the admin theme.
   *
   * @param string $setting
   *   The dark mode setting of Default Admin.
   * @param bool|null $dark
   *   Whether the diagram is expected to be dark, or NULL to follow the system
   *   theme of the browser.
   */
  #[DataProvider('dataProviderAdminDarkMode')]
  public function testAdminDarkMode(string $setting, ?bool $dark): void {
    $this->container->get('theme_installer')->install(['default_admin']);
    $this->config('system.theme')->set('admin', 'default_admin')->save();
    $this->config('default_admin.settings')->set('enable_dark_mode', $setting)->save();

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalLogin($this->drupalCreateUser(['view nexus content model', 'view the administration theme']));

    // Auto follows the system theme of the browser, which varies by machine.
    $dark ??= (bool) $this->getSession()->evaluateScript('window.matchMedia("(prefers-color-scheme: dark)").matches');

    // Nexus falls back to the theme saved in the browser, so save the opposite
    // one.
    $saved = $dark ? 'light' : 'dark';
    $this->getSession()->executeScript(sprintf('localStorage.setItem("nexusTheme", "%s")', $saved));

    $this->drupalGet('admin/reports/nexus');

    // Nexus marks its theme with a class inside its shadow root.
    $class = $dark ? 'sl-theme-dark' : 'sl-theme-light';
    $this->assertJsCondition(sprintf('document.querySelector("[data-drexus-diagram]").shadowRoot?.querySelector(".%s") != null', $class), 20000);
    $this->createAutoScreenshot();
  }

  /**
   * Provides data for testing the admin dark mode.
   */
  public static function dataProviderAdminDarkMode(): array {
    return [
      'dark mode on' => ['1', TRUE],
      'dark mode off' => ['0', FALSE],
      'dark mode auto' => ['auto', NULL],
    ];
  }

}
