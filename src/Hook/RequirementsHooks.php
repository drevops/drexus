<?php

declare(strict_types=1);

namespace Drupal\drexus\Hook;

use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\drexus\NexusLibrary;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reports whether the Nexus library is complete and recent enough.
 */
class RequirementsHooks {

  use StringTranslationTrait;

  /**
   * The file that states the Nexus version, relative to the Drupal root.
   */
  protected const VERSION_PATH = NexusLibrary::DIRECTORY . '/dist/version.txt';

  /**
   * The longest version file that is read, in bytes.
   */
  protected const VERSION_LENGTH = 64;

  public function __construct(
    #[Autowire(param: 'app.root')]
    protected string $root,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   *
   * @return array<string, array<string, mixed>>
   *   The requirements.
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    return ['drexus_nexus_library' => ['title' => $this->t('Nexus library')] + $this->libraryStatus()];
  }

  /**
   * Describes the state of the installed library.
   *
   * @return array<string, mixed>
   *   The requirement's value, severity and, for a problem, description.
   */
  protected function libraryStatus(): array {
    $directory = $this->root . '/' . NexusLibrary::DIRECTORY;
    $missing = array_filter(NexusLibrary::FILES, fn(string $file): bool => !is_file($directory . '/' . $file));
    $command = NexusLibrary::installCommand($this->root);

    if ($missing !== []) {
      return [
        'value' => count($missing) === count(NexusLibrary::FILES) ? $this->t('Not installed') : $this->t('Incomplete'),
        'description' => $this->t('The content model diagram needs these missing files: %files. Run %drush or %dr. To install a <a href=":url">Nexus release</a> into the %dir directory by hand, follow the steps in the README.md file of Drexus, which check the archive first.', [
          '%files' => implode(', ', array_map(static fn(string $file): string => '/' . NexusLibrary::DIRECTORY . '/' . $file, $missing)),
          '%drush' => 'drush ' . $command,
          '%dr' => 'vendor/bin/dr ' . $command,
          '%dir' => '/' . NexusLibrary::DIRECTORY,
          ':url' => NexusLibrary::RELEASES_URL,
        ]),
        'severity' => RequirementSeverity::Warning,
      ];
    }

    // Every supported release ships the version file.
    if (!is_file($this->root . '/' . self::VERSION_PATH)) {
      return $this->outdatedStatus($this->t('Older than @minimum', ['@minimum' => NexusLibrary::MINIMUM_VERSION]), $command);
    }

    $version = $this->installedVersion();

    if ($version === NULL) {
      return [
        'value' => $this->t('Installed, version unknown'),
        'severity' => RequirementSeverity::Info,
      ];
    }

    if ($this->isUnsupported($version)) {
      return $this->outdatedStatus($version, $command);
    }

    return [
      'value' => $version,
      'severity' => RequirementSeverity::OK,
    ];
  }

  /**
   * Describes a library that is older than the supported minimum.
   *
   * @param string|\Stringable $value
   *   The requirement's value.
   * @param string $command
   *   The console command that installs the library.
   *
   * @return array<string, mixed>
   *   The requirement's value, severity and description.
   */
  protected function outdatedStatus(string|\Stringable $value, string $command): array {
    return [
      'value' => $value,
      'description' => $this->t('Drexus supports Nexus %minimum or later. Run %drush or %dr. To replace the %dir directory with a newer <a href=":url">Nexus release</a> by hand, follow the steps in the README.md file of Drexus, which check the archive first.', [
        '%drush' => 'drush ' . $command,
        '%dr' => 'vendor/bin/dr ' . $command,
        '%minimum' => NexusLibrary::MINIMUM_VERSION,
        '%dir' => '/' . NexusLibrary::DIRECTORY,
        ':url' => NexusLibrary::RELEASES_URL,
      ]),
      'severity' => RequirementSeverity::Warning,
    ];
  }

  /**
   * Checks whether a version is older than the supported minimum.
   */
  protected function isUnsupported(string $version): bool {
    [$release] = explode('-', $version, 2);

    // version_compare() ranks a numeric suffix, such as "-1", above the
    // release, so a pre-release is detected by the suffix itself.
    if ($release === NexusLibrary::MINIMUM_VERSION) {
      return $version !== $release;
    }

    return version_compare($release, NexusLibrary::MINIMUM_VERSION, '<');
  }

  /**
   * Reads the version of the installed library.
   *
   * @return string|null
   *   The version, or NULL when the library doesn't state a readable one.
   */
  protected function installedVersion(): ?string {
    $path = $this->root . '/' . self::VERSION_PATH;

    if (!is_readable($path)) {
      return NULL;
    }

    // 1 byte over the limit shows that the file is too long to be a version.
    $contents = (string) file_get_contents($path, FALSE, NULL, 0, self::VERSION_LENGTH + 1);

    if (strlen($contents) > self::VERSION_LENGTH) {
      return NULL;
    }

    $version = trim($contents);

    return preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/D', $version) === 1 ? $version : NULL;
  }

}
