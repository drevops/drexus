<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\drexus\ContentModelReader;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how the reader handles the PHP errors of a storage.
 */
#[CoversClass(ContentModelReader::class)]
#[Group('drexus')]
class ContentModelReaderUnitTest extends UnitTestCase {

  /**
   * Tests looking up a bundle in a storage that causes a PHP error.
   *
   * @param \Closure $trigger
   *   Causes the error.
   * @param bool|null $expected
   *   The expected result.
   * @param int[] $expected_levels
   *   The levels of the errors that the handler of the site gets.
   * @param int $reporting
   *   The reporting level of the site.
   */
  #[DataProvider('dataProviderHasBundle')]
  public function testHasBundle(\Closure $trigger, ?bool $expected, array $expected_levels, int $reporting = E_ALL): void {
    $storage = $this->createMock(StorageInterface::class);
    $storage->method('listAll')->willReturnCallback(function () use ($trigger): array {
      $trigger();

      return ['node.type.article'];
    });
    $reader = new ContentModelReader($storage, fn(): StorageInterface => $storage, $this->createMock(LoggerChannelFactoryInterface::class));

    $levels = [];
    $handler = function (int $level) use (&$levels): bool {
      $levels[] = $level;

      return TRUE;
    };
    set_error_handler($handler);
    $original = error_reporting($reporting);

    try {
      $actual = $reader->hasBundle(TRUE, 'node', 'article');
      // Setting a handler returns the one before it.
      $current = set_error_handler(NULL);
      restore_error_handler();
      $restored = error_reporting();
    }
    finally {
      error_reporting($original);
      restore_error_handler();
    }

    $this->assertSame($expected, $actual);
    $this->assertSame($expected_levels, $levels);
    $this->assertSame($handler, $current);
    $this->assertSame($reporting, $restored);
  }

  /**
   * Provides data for testing the lookup of a bundle.
   */
  public static function dataProviderHasBundle(): array {
    return [
      'no error' => [static fn(): null => NULL, TRUE, []],
      'warning' => [static fn(): string|false => file_get_contents(__DIR__ . '/missing'), NULL, []],
      'silenced warning' => [static fn(): string|false => @file_get_contents(__DIR__ . '/missing'), TRUE, [E_WARNING]],
      'warning on a site that reports no error' => [static fn(): string|false => file_get_contents(__DIR__ . '/missing'), NULL, [], 0],
      'silenced warning on a site that reports no error' => [static fn(): string|false => @file_get_contents(__DIR__ . '/missing'), TRUE, [E_WARNING], 0],
      'notice' => [static fn(): bool => trigger_error('Notice', E_USER_NOTICE), TRUE, [E_USER_NOTICE]],
    ];
  }

}
