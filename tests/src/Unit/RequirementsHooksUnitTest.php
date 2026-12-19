<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\drexus\Hook\RequirementsHooks;
use Drupal\Tests\UnitTestCase;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the Nexus library requirement.
 */
#[CoversClass(RequirementsHooks::class)]
#[Group('drexus')]
class RequirementsHooksUnitTest extends UnitTestCase {

  /**
   * Tests the requirement with and without the library.
   *
   * @param array<string, mixed> $structure
   *   The Drupal root's files, in the vfsStream structure.
   * @param string $expected_value
   *   The expected requirement value.
   * @param \Drupal\Core\Extension\Requirement\RequirementSeverity $expected_severity
   *   The expected requirement severity.
   * @param bool $expect_description
   *   Whether the requirement is expected to carry install instructions.
   */
  #[DataProvider('dataProviderRuntimeRequirements')]
  public function testRuntimeRequirements(array $structure, string $expected_value, RequirementSeverity $expected_severity, bool $expect_description): void {
    $root = vfsStream::setup('root', NULL, $structure);

    $hooks = new RequirementsHooks($root->url());
    $hooks->setStringTranslation($this->getStringTranslationStub());

    $requirements = $hooks->runtimeRequirements();

    $this->assertSame(['drexus_nexus_library'], array_keys($requirements));

    $requirement = $requirements['drexus_nexus_library'];
    $this->assertSame('Nexus library', (string) $requirement['title']);
    $this->assertSame($expected_value, (string) $requirement['value']);
    $this->assertSame($expected_severity, $requirement['severity']);

    if (!$expect_description) {
      $this->assertArrayNotHasKey('description', $requirement);

      return;
    }

    $this->assertStringContainsString('/libraries/nexus/dist/nexus.js', (string) $requirement['description']);
    $this->assertStringContainsString('https://github.com/drevops/nexus/releases', (string) $requirement['description']);
  }

  /**
   * Provides data for testing the requirement.
   */
  public static function dataProviderRuntimeRequirements(): array {
    return [
      'library installed' => [['libraries' => ['nexus' => ['dist' => ['nexus.js' => '', 'nexus.css' => '']]]], 'Installed', RequirementSeverity::OK, FALSE],
      'no libraries directory' => [[], 'Not installed', RequirementSeverity::Warning, TRUE],
      'library without the embed script' => [['libraries' => ['nexus' => ['index.html' => '']]], 'Not installed', RequirementSeverity::Warning, TRUE],
      'embed script path is a directory' => [['libraries' => ['nexus' => ['dist' => ['nexus.js' => []]]]], 'Not installed', RequirementSeverity::Warning, TRUE],
    ];
  }

}
