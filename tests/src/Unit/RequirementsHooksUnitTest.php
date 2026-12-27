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
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests the Nexus library requirement.
 */
#[CoversClass(RequirementsHooks::class)]
#[Group('drexus')]
class RequirementsHooksUnitTest extends UnitTestCase {

  /**
   * Tests the requirement for each state of the library.
   *
   * @param array<string, mixed> $dist
   *   The library's "dist" directory, in the vfsStream structure.
   * @param string $expected_value
   *   The expected requirement value.
   * @param \Drupal\Core\Extension\Requirement\RequirementSeverity $expected_severity
   *   The expected requirement severity.
   * @param list<string> $expected_description
   *   Substrings of the description, or none when no description is expected.
   * @param list<string> $excluded_description
   *   Substrings that the description must not contain.
   */
  #[DataProvider('dataProviderRuntimeRequirements')]
  public function testRuntimeRequirements(array $dist, string $expected_value, RequirementSeverity $expected_severity, array $expected_description = [], array $excluded_description = []): void {
    $root = vfsStream::setup('root', NULL, ['libraries' => ['nexus' => ['dist' => $dist]]]);

    $requirement = $this->requirement($root->url());

    $this->assertSame('Nexus library', (string) $requirement['title']);
    $this->assertSame($expected_value, (string) $requirement['value']);
    $this->assertSame($expected_severity, $requirement['severity']);

    if ($expected_description === []) {
      $this->assertArrayNotHasKey('description', $requirement);

      return;
    }

    $this->assertStringContainsString('follow the steps in the README.md file of Drexus, which check the archive first', (string) $requirement['description']);

    foreach ($expected_description as $substring) {
      $this->assertStringContainsString($substring, (string) $requirement['description']);
    }

    foreach ($excluded_description as $substring) {
      $this->assertStringNotContainsString($substring, (string) $requirement['description']);
    }
  }

  /**
   * Provides data for testing the requirement.
   */
  public static function dataProviderRuntimeRequirements(): array {
    $files = ['nexus.js' => '', 'nexus.css' => ''];
    $js = '/libraries/nexus/dist/nexus.js';
    $css = '/libraries/nexus/dist/nexus.css';
    $releases = 'https://github.com/drevops/nexus/releases';
    $unknown = 'Installed, version unknown';
    $drush = 'drush drexus:install-library --replace';
    $dr = 'vendor/bin/dr drexus:install-library --replace';

    return [
      'no files' => [[], 'Not installed', RequirementSeverity::Warning, [$js, $css, $releases, $drush, $dr]],
      'no embed script' => [['nexus.css' => '', 'version.txt' => '1.3.0'], 'Incomplete', RequirementSeverity::Warning, [$js, $releases, $drush, $dr], [$css]],
      'no stylesheet' => [['nexus.js' => '', 'version.txt' => '1.3.0'], 'Incomplete', RequirementSeverity::Warning, [$css, $releases], [$js]],
      'embed script is a directory' => [['nexus.js' => [], 'nexus.css' => ''], 'Incomplete', RequirementSeverity::Warning, [$js], [$css]],
      'minimum version' => [$files + ['version.txt' => "1.3.0\n"], '1.3.0', RequirementSeverity::OK],
      'newer version' => [$files + ['version.txt' => '1.10.0'], '1.10.0', RequirementSeverity::OK],
      'older version' => [$files + ['version.txt' => '1.2.0'], '1.2.0', RequirementSeverity::Warning, ['1.3.0', $releases, $drush, $dr]],
      'pre-release of the minimum' => [$files + ['version.txt' => '1.3.0-rc.1'], '1.3.0-rc.1', RequirementSeverity::Warning, ['1.3.0']],
      'numeric pre-release of the minimum' => [$files + ['version.txt' => '1.3.0-1'], '1.3.0-1', RequirementSeverity::Warning, ['1.3.0']],
      'pre-release of a newer version' => [$files + ['version.txt' => '1.4.0-rc.1'], '1.4.0-rc.1', RequirementSeverity::OK],
      'text past the read limit' => [$files + ['version.txt' => '1.3.0' . str_repeat(' ', 59) . 'garbage'], $unknown, RequirementSeverity::Info],
      'no version file' => [$files, 'Older than 1.3.0', RequirementSeverity::Warning, ['1.3.0', $releases, $drush, $dr]],
      'version path is a directory' => [$files + ['version.txt' => []], 'Older than 1.3.0', RequirementSeverity::Warning, ['1.3.0']],
      'empty version file' => [$files + ['version.txt' => ''], $unknown, RequirementSeverity::Info],
      'unstamped version' => [$files + ['version.txt' => 'dev'], $unknown, RequirementSeverity::Info],
      'markup in the version file' => [$files + ['version.txt' => '1.3.0<script>'], $unknown, RequirementSeverity::Info],
      'oversized version file' => [$files + ['version.txt' => str_repeat('1', 100) . '.0.0'], $unknown, RequirementSeverity::Info],
    ];
  }

  /**
   * Tests that a site with no library directory gets the plain command.
   */
  public function testRuntimeRequirementsNoLibrary(): void {
    $requirement = $this->requirement(vfsStream::setup()->url());

    $this->assertSame('Not installed', (string) $requirement['value']);
    $this->assertStringContainsString('drush drexus:install-library', (string) $requirement['description']);
    $this->assertStringContainsString('vendor/bin/dr drexus:install-library', (string) $requirement['description']);
    $this->assertStringNotContainsString('--replace', (string) $requirement['description']);
  }

  /**
   * Tests that a broken symbolic link gets the command that replaces it.
   */
  public function testRuntimeRequirementsBrokenSymlink(): void {
    // The virtual file system of vfsStream has no symbolic links.
    $root = $this->root . '/sites/simpletest/drexus-' . bin2hex(random_bytes(8));
    mkdir($root . '/libraries', 0777, TRUE);
    symlink($root . '/missing', $root . '/libraries/nexus');

    try {
      $requirement = $this->requirement($root);
    }
    finally {
      (new Filesystem())->remove($root);
    }

    $this->assertSame('Not installed', (string) $requirement['value']);
    $this->assertStringContainsString('drush drexus:install-library --replace', (string) $requirement['description']);
  }

  /**
   * Tests that a version file without read access gives an unknown version.
   */
  public function testRuntimeRequirementsUnreadableVersionFile(): void {
    $root = vfsStream::setup('root', NULL, ['libraries' => ['nexus' => ['dist' => ['nexus.js' => '', 'nexus.css' => '', 'version.txt' => '1.3.0']]]]);
    $root->getChild('libraries/nexus/dist/version.txt')->chmod(0000);

    $requirement = $this->requirement($root->url());

    $this->assertSame('Installed, version unknown', (string) $requirement['value']);
    $this->assertSame(RequirementSeverity::Info, $requirement['severity']);
  }

  /**
   * Returns the library requirement for a Drupal root.
   *
   * @return array<string, mixed>
   *   The requirement.
   */
  protected function requirement(string $root): array {
    $hooks = new RequirementsHooks($root);
    $hooks->setStringTranslation($this->getStringTranslationStub());

    $requirements = $hooks->runtimeRequirements();

    $this->assertSame(['drexus_nexus_library'], array_keys($requirements));

    return $requirements['drexus_nexus_library'];
  }

}
