<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\FunctionalJavascript;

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
    $this->assertNotFalse($account);
    $this->drupalLogin($account);

    $this->drupalGet('admin/reports/nexus');

    // Nexus draws inside a shadow root on the element.
    $this->assertJsCondition('typeof window.Nexus !== "undefined"');
    $this->assertJsCondition('document.querySelector("[data-drexus-diagram]").shadowRoot !== null', 20000);
    $this->createAutoScreenshot();
  }

}
