<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\drexus\NexusLibrary;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that every place that pins Nexus pins the same release.
 */
#[CoversClass(NexusLibrary::class)]
#[Group('drexus')]
class NexusLibraryUnitTest extends UnitTestCase {

  /**
   * Tests the package in the development build.
   */
  public function testComposerDevelopmentPackage(): void {
    $composer = json_decode($this->projectFile('composer.dev.json'), TRUE, flags: JSON_THROW_ON_ERROR);

    $this->assertPackage($composer['repositories']['nexus']['package']);
    $this->assertSame(NexusLibrary::VERSION, $composer['require-dev']['drevops/nexus']);
  }

  /**
   * Tests the instructions in the README.
   */
  public function testReadme(): void {
    $readme = $this->projectFile('README.md');

    $this->assertSame(1, preg_match('/```json\n(.*?"drevops\/nexus".*?)```/s', $readme, $matches));
    $package = json_decode($matches[1], TRUE, flags: JSON_THROW_ON_ERROR)['package'];
    $this->assertPackage($package);

    $composer = json_decode($this->projectFile('composer.dev.json'), TRUE, flags: JSON_THROW_ON_ERROR);
    $this->assertSame($composer['repositories']['nexus']['package']['dist']['shasum'], $package['dist']['shasum']);

    preg_match_all('/drevops\/nexus:([\w.-]+)|nexus-(\d[\w.-]*)\.tar\.gz|installs Nexus (\d+\.\d+\.\d+)/', $readme, $matches, PREG_SET_ORDER);
    $versions = array_map(static fn(array $match): string => end($match), $matches);
    $this->assertGreaterThanOrEqual(4, count($versions));
    $this->assertSame([NexusLibrary::VERSION], array_values(array_unique($versions)));
  }

  /**
   * Tests that the manual installation checks the archive before extraction.
   */
  public function testReadmeManualInstallation(): void {
    $this->assertSame(1, preg_match('/^#### Install by hand\n(.*?)^## /ms', $this->projectFile('README.md'), $matches));
    [, $steps] = $matches;

    $command = strpos($steps, 'shasum -a 256 nexus-' . NexusLibrary::VERSION . '.tar.gz');
    $digest = strpos($steps, '`' . NexusLibrary::SHA256 . '`');
    $extraction = strpos($steps, 'Extract the archive into `' . NexusLibrary::DIRECTORY . '`');

    $this->assertIsInt($command);
    $this->assertIsInt($digest);
    $this->assertIsInt($extraction);
    $this->assertLessThan($digest, $command);
    $this->assertLessThan($extraction, $digest);
  }

  /**
   * Tests that the status report accepts the version that is installed.
   */
  public function testMinimumVersion(): void {
    $composer = json_decode($this->projectFile('composer.dev.json'), TRUE, flags: JSON_THROW_ON_ERROR);

    $this->assertGreaterThanOrEqual(0, version_compare($composer['require-dev']['drevops/nexus'], NexusLibrary::MINIMUM_VERSION));
    $this->assertStringContainsString('older than ' . NexusLibrary::MINIMUM_VERSION, $this->projectFile('README.md'));
  }

  /**
   * Tests that Drupal loads the script that the module installs.
   */
  public function testLibraryDefinition(): void {
    $libraries = Yaml::decode($this->projectFile('drexus.libraries.yml'));

    $this->assertContains('dist/nexus.js', NexusLibrary::FILES);
    $this->assertSame(['/' . NexusLibrary::DIRECTORY . '/dist/nexus.js'], array_keys($libraries['nexus']['js']));
  }

  /**
   * Asserts that a Composer package is the release that the module installs.
   *
   * @param array<string, mixed> $package
   *   The package definition.
   */
  protected function assertPackage(array $package): void {
    $this->assertSame('drevops/nexus', $package['name']);
    $this->assertSame(NexusLibrary::VERSION, $package['version']);
    $this->assertSame(NexusLibrary::ARCHIVE_URL, $package['dist']['url']);
  }

  /**
   * Returns the content of a file in the project root.
   */
  protected function projectFile(string $name): string {
    return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $name);
  }

}
