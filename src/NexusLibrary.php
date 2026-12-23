<?php

declare(strict_types=1);

namespace Drupal\drexus;

use Drupal\drexus\Command\InstallLibraryCommand;

/**
 * Describes the Nexus library that Drexus loads.
 */
final class NexusLibrary {

  /**
   * The Nexus version that the module installs.
   */
  public const string VERSION = '1.3.0';

  /**
   * The SHA-256 digest of the release archive of the installed version.
   */
  public const string SHA256 = 'dedd5aee0275423c9665922dddc2abb550110d34a2b1e5da5c5e82436087dc5f';

  /**
   * The address of the Nexus releases.
   */
  public const string RELEASES_URL = 'https://github.com/drevops/nexus/releases';

  /**
   * The address of the release archive of the installed version.
   */
  public const string ARCHIVE_URL = self::RELEASES_URL . '/download/' . self::VERSION . '/nexus-' . self::VERSION . '.tar.gz';

  /**
   * The lowest Nexus version that Drexus supports.
   */
  public const string MINIMUM_VERSION = '1.3.0';

  /**
   * The directory of the library, relative to the Drupal root.
   */
  public const string DIRECTORY = 'libraries/nexus';

  /**
   * The files that Drexus needs, relative to the library directory.
   */
  public const array FILES = ['dist/nexus.js', 'dist/nexus.css'];

  /**
   * The extensions of the files that the release archive can hold.
   */
  public const array EXTENSIONS = ['css', 'html', 'js', 'json', 'md', 'png', 'svg', 'txt'];

  /**
   * The extensions that no part of a path in the release archive can have.
   *
   * A web server can run a file by an extension anywhere in its name, such as
   * "x.php.txt". Each item is a part of a regular expression.
   */
  public const array BLOCKED_EXTENSIONS = [
    'php\d*',
    'phtml',
    'pht',
    'phar',
    'phps',
    'cgi',
    'pl',
    'py',
    'sh',
    'shtml',
    'asp',
    'aspx',
    'jsp',
  ];

  /**
   * Checks whether something is at a path, also a broken symbolic link.
   */
  public static function pathExists(string $path): bool {
    return file_exists($path) || is_link($path);
  }

  /**
   * Returns the console command that installs the library on a site.
   *
   * @param string $root
   *   The Drupal root.
   *
   * @return string
   *   The command name, with the option that the existing files call for.
   */
  public static function installCommand(string $root): string {
    return InstallLibraryCommand::NAME . (self::pathExists($root . '/' . self::DIRECTORY) ? ' --replace' : '');
  }

}
