<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\FunctionalJavascript;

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
