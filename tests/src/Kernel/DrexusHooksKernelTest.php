<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Kernel;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use Drupal\KernelTests\KernelTestBase;

/**
 * Tests the hooks of the drexus module.
 */
#[Group('drexus')]
#[RunTestsInSeparateProcesses]
class DrexusHooksKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['config', 'system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // The user module deletes the data of every module that is uninstalled.
    $this->installSchema('user', ['users_data']);

    // The module installer runs hook_install(), which enabling the module
    // through $modules skips.
    $this->container->get('module_installer')->install(['drexus']);
  }

  /**
   * Tests that installing the module saves its settings and its route.
   */
  public function testInstall(): void {
    $this->assertEquals('Default content to be displayed if JS is disabled.', $this->config('drexus.settings')->get('text'));

    $route = $this->container->get('router.route_provider')->getRouteByName('drexus.settings_form');
    $this->assertEquals('/admin/config/development/drexus', $route->getPath());
  }

  /**
   * Tests that uninstalling the module removes its settings.
   */
  public function testUninstall(): void {
    $this->container->get('module_installer')->uninstall(['drexus']);

    $this->assertTrue($this->config('drexus.settings')->isNew());
  }

  /**
   * Tests that every page gets the global library.
   */
  public function testPageAttachments(): void {
    $attachments = [];

    drexus_page_attachments($attachments);

    $this->assertEquals(['drexus/global'], $attachments['#attached']['library']);
  }

  /**
   * Tests the elements that every page gets at its bottom.
   */
  #[DataProvider('dataProviderPageBottom')]
  public function testPageBottom(?string $text, ?string $expected_noscript): void {
    $config = $this->config('drexus.settings');

    if ($text === NULL) {
      $config->clear('text')->save();
    }
    else {
      $config->set('text', $text)->save();
    }

    $page_bottom = [];

    drexus_page_bottom($page_bottom);

    if ($expected_noscript === NULL) {
      $this->assertArrayNotHasKey('drexus', $page_bottom);
    }
    else {
      $this->assertEquals(['#type' => 'html_tag', '#tag' => 'noscript', '#value' => $expected_noscript], $page_bottom['drexus']);
    }

    $this->assertEquals(['#type' => 'html_tag', '#tag' => 'div', '#attributes' => ['data-drexus-time' => TRUE]], $page_bottom['drexus_time']);
  }

  /**
   * Provides data for testing the page bottom elements.
   */
  public static function dataProviderPageBottom(): array {
    return [
      ['<p>This is <strong>bold</strong> text.</p>', 'This is bold text.'],
      ['', NULL],
      [NULL, NULL],
    ];
  }

}
