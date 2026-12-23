<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Functional;

use Behat\Mink\Driver\BrowserKitDriver;
use Drupal\drexus\DiagramLayout;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests saving and resetting the layout of the diagram.
 */
#[Group('drexus')]
#[RunTestsInSeparateProcesses]
class LayoutFunctionalTest extends BrowserTestBase {

  /**
   * The permissions to see the diagram and save its layout.
   */
  protected const PERMISSIONS = ['view nexus content model', 'save nexus diagram layout'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['drexus', 'node'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->container->get('config.storage.sync')->write('node.type.article', ['name' => 'Article']);
  }

  /**
   * Tests that a saved layout applies to every viewer until it is reset.
   */
  public function testSaveAndReset(): void {
    $editor = $this->drupalCreateUser(self::PERMISSIONS);
    $viewer = $this->drupalCreateUser(['view nexus content model']);

    $this->drupalLogin($editor);
    $this->drupalGet('admin/reports/nexus');
    $this->assertSession()->linkNotExists('Reset layout');
    $this->assertArrayNotHasKey('layout', $this->getDrupalSettings()['drexus']);

    $this->saveLayout('{"node.article":{"x":10.4,"y":-20},"node.deleted":{"x":1,"y":2}}');
    $this->assertSession()->statusMessageContains('The layout of the diagram has been saved.', 'status');
    $this->assertSession()->addressEquals('admin/reports/nexus');

    $layout = ['node.article' => ['x' => 10, 'y' => -20], 'node.deleted' => ['x' => 1, 'y' => 2]];
    $this->assertSame($layout, $this->getDrupalSettings()['drexus']['layout']);

    $this->drupalLogin($viewer);

    foreach (['active', 'sync', 'compare'] as $source) {
      $this->drupalGet('admin/reports/nexus', ['query' => ['source' => $source]]);
      $this->assertSame($layout, $this->getDrupalSettings()['drexus']['layout']);
      $this->assertSession()->buttonNotExists('Save layout');
      $this->assertSession()->linkNotExists('Reset layout');
    }

    $this->drupalGet('admin/reports/nexus/node/article');
    $this->assertArrayNotHasKey('layout', $this->getDrupalSettings()['drexus']);

    $this->drupalLogin($editor);
    $this->drupalGet('admin/reports/nexus');
    $this->clickLink('Reset layout');
    $this->assertSession()->pageTextContains('Are you sure you want to reset the layout of the diagram?');
    $this->assertSame($layout, $this->savedLayout());

    $this->submitForm([], 'Reset layout');
    $this->assertSession()->addressEquals('admin/reports/nexus');
    $this->assertSession()->statusMessageContains('The layout of the diagram has been reset.', 'status');
    $this->assertArrayNotHasKey('layout', $this->getDrupalSettings()['drexus']);
    $this->assertSame([], $this->savedLayout());
  }

  /**
   * Tests who can save and reset the layout, and on which diagram.
   */
  public function testAccess(): void {
    $layout = ['node.article' => ['x' => 1, 'y' => 2]];
    $this->container->get(DiagramLayout::class)->save($layout);

    foreach ([NULL, ['view nexus content model'], ['save nexus diagram layout']] as $permissions) {
      if ($permissions !== NULL) {
        $this->drupalLogin($this->drupalCreateUser($permissions));
      }

      $this->drupalGet('admin/reports/nexus/layout/reset');
      $this->assertSession()->statusCodeEquals(403);

      // The form is missing, so its values do nothing.
      $this->post('/admin/reports/nexus', ['form_id' => 'drexus_save_layout', 'layout' => '{"node.article":{"x":9,"y":9}}', 'op' => 'Save layout']);
      $this->assertSame($layout, $this->savedLayout());
    }

    $this->drupalLogin($this->drupalCreateUser(self::PERMISSIONS));

    $this->drupalGet('admin/reports/nexus');
    $this->assertSession()->buttonExists('Save layout');

    foreach (['admin/reports/nexus?source=sync', 'admin/reports/nexus?source=compare', 'admin/reports/nexus/node/article'] as $path) {
      $this->drupalGet($this->getAbsoluteUrl('/' . $path));
      $this->assertSession()->statusCodeEquals(200);
      $this->assertSession()->buttonNotExists('Save layout');
    }
  }

  /**
   * Tests that a forged request and an invalid layout change nothing.
   */
  public function testRejected(): void {
    $layout = ['node.article' => ['x' => 1, 'y' => 2]];
    $this->container->get(DiagramLayout::class)->save($layout);
    $this->drupalLogin($this->drupalCreateUser(self::PERMISSIONS));

    foreach (['', '[]', '{"node.article":{"x":"1","y":2}}'] as $value) {
      $this->drupalGet('admin/reports/nexus');
      $this->saveLayout($value);
      $this->assertSession()->statusMessageContains('the page sent no valid layout', 'error');
      $this->assertSame($layout, $this->savedLayout());
    }

    // Another site can send the request, but not the token of the form.
    foreach (['admin/reports/nexus' => 'drexus_save_layout', 'admin/reports/nexus/layout/reset' => 'drexus_reset_layout'] as $path => $form_id) {
      foreach ([[], ['form_token' => 'forged']] as $token) {
        $this->post('/' . $path, $token + [
          'form_id' => $form_id,
          'layout' => '{"node.article":{"x":9,"y":9}}',
          'confirm' => '1',
          'op' => $form_id === 'drexus_save_layout' ? 'Save layout' : 'Reset layout',
        ]);
        $this->assertSession()->pageTextContains('The form has become outdated.');
        $this->assertSame($layout, $this->savedLayout());
      }
    }
  }

  /**
   * Tests that uninstalling the module removes the layout.
   */
  public function testUninstall(): void {
    $this->container->get(DiagramLayout::class)->save(['node.article' => ['x' => 1, 'y' => 2]]);

    $this->container->get('module_installer')->uninstall(['drexus']);

    $this->assertSame([], \Drupal::keyValue(DiagramLayout::COLLECTION)->getAll());
  }

  /**
   * Submits a layout, as the behavior of the page does.
   */
  protected function saveLayout(string $json): void {
    $this->assertSession()->hiddenFieldExists('layout')->setValue($json);
    $this->submitForm([], 'Save layout');
  }

  /**
   * Sends a POST request in the session of the current user.
   *
   * @param string $path
   *   The path, with a leading slash.
   * @param array<string, string> $values
   *   The values.
   */
  protected function post(string $path, array $values): void {
    $driver = $this->getSession()->getDriver();

    if (!$driver instanceof BrowserKitDriver) {
      throw new \LogicException('The test needs the BrowserKit driver.');
    }

    $driver->getClient()->request('POST', $this->getAbsoluteUrl($path), $values);
  }

  /**
   * Returns the layout in the storage.
   *
   * @return array<int|string, array<string, int>>
   *   The layout.
   */
  protected function savedLayout(): array {
    return $this->container->get(DiagramLayout::class)->load();
  }

}
