<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests which dependency updates need a person to merge them.
 */
#[CoversNothing]
#[Group('drexus')]
class RenovateConfigUnitTest extends UnitTestCase {

  /**
   * Tests that a person merges the updates of container images.
   */
  public function testContainerImages(): void {
    $config = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/renovate.json'), TRUE, flags: JSON_THROW_ON_ERROR);

    $defaults = ['automerge' => $config['automerge']];
    $image = $defaults;
    $other = $defaults;

    // Renovate applies the matching rules in order, and a later rule overrides
    // an earlier one.
    foreach ($config['packageRules'] as $rule) {
      if (($rule['matchPackageNames'] ?? []) === ['*']) {
        $image = $rule + $image;
        $other = $rule + $other;
      }

      if (($rule['matchDatasources'] ?? []) === ['docker']) {
        $image = $rule + $image;
      }
    }

    $this->assertFalse($image['automerge']);
    $this->assertTrue($other['automerge']);
    // Renovate merges a group automatically only when every update in it
    // allows that, so the images need a group of their own.
    $this->assertNotSame($other['groupSlug'], $image['groupSlug']);
  }

}
