<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Kernel;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;
use Drupal\KernelTests\KernelTestBase;

/**
 * Tests the DrexusService class.
 */
#[Group('drexus')]
#[RunTestsInSeparateProcesses]
class DrexusServiceKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['drexus'];

  /**
   * The DrexusService instance.
   *
   * @var \Drupal\drexus\DrexusService
   */
  protected $drexusService;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['drexus']);

    $this->config('drexus.settings')
      ->set('text', '<p>This is <strong>bold</strong> text.</p>')
      ->save();

    $this->drexusService = $this->container->get('drexus.service');
  }

  /**
   * Tests the getText method of DrexusService.
   */
  public function testGetText(): void {
    $text = $this->drexusService->getText();

    // Assert that the text is sanitized and contains no HTML tags.
    $this->assertEquals('This is bold text.', $text);
  }

}
