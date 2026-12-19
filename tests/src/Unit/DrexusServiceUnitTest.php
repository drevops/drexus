<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use Drupal\Tests\UnitTestCase;
use Drupal\drexus\DrexusService;

/**
 * Tests the DrexusService class.
 */
#[Group('drexus')]
class DrexusServiceUnitTest extends UnitTestCase {

  /**
   * Tests the getText method of DrexusService.
   *
   * @covers \Drupal\drexus\DrexusService::getText
   */
  #[DataProvider('dataProviderGetText')]
  public function testGetText(array $settings, string $expected): void {
    $service = new DrexusService($this->getConfigFactoryStub(['drexus.settings' => $settings]));

    $this->assertSame($expected, $service->getText());
  }

  /**
   * Provides data for testing the getText method.
   */
  public static function dataProviderGetText(): array {
    return [
      [['text' => '<p>This is <strong>bold</strong> text.</p>'], 'This is bold text.'],
      [['text' => ''], ''],
      [[], ''],
    ];
  }

  /**
   * Tests the sanitize method of DrexusService.
   *
   * @covers \Drupal\drexus\DrexusService::sanitize
   */
  #[DataProvider('dataProviderSanitize')]
  public function testSanitize(string $input, string $expected): void {
    $this->assertEquals($expected, DrexusService::sanitize($input));
  }

  /**
   * Provides data for testing the sanitize method.
   */
  public static function dataProviderSanitize(): array {
    return [
      ['', ''],
      ['<p>This is <strong>bold</strong> text.</p>', 'This is bold text.'],
      ['<div><span>This is some <em>italic</em> text.</span></div>', 'This is some italic text.'],
      ['<script>alert("Hello!");</script>', 'alert("Hello!");'],
    ];
  }

}
