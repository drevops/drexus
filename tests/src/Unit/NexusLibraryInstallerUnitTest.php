<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\drexus\NexusLibrary;
use Drupal\drexus\NexusLibraryException;
use Drupal\drexus\NexusLibraryInstaller;
use Drupal\Tests\drexus\Traits\NexusArchiveTrait;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests the installation of the Nexus library.
 */
#[CoversClass(NexusLibraryInstaller::class)]
#[Group('drexus')]
class NexusLibraryInstallerUnitTest extends UnitTestCase {

  use NexusArchiveTrait;

  /**
   * The directory that holds the files of the test.
   */
  protected string $directory;

  /**
   * The Drupal root of the test.
   */
  protected string $drupalRoot;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // The virtual file system of vfsStream has no symbolic links.
    $this->directory = $this->root . '/sites/simpletest/drexus-' . bin2hex(random_bytes(8));
    $this->drupalRoot = $this->directory . '/web';
    mkdir($this->drupalRoot . '/libraries', 0777, TRUE);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    chmod($this->drupalRoot, 0777);

    if (is_dir($this->drupalRoot . '/libraries')) {
      chmod($this->drupalRoot . '/libraries', 0777);
    }

    (new Filesystem())->remove($this->directory);

    parent::tearDown();
  }

  /**
   * Tests a site that has no library.
   */
  public function testInstall(): void {
    $this->assertNull($this->installer(static::release([['docs/', '', '5'], ['docs/README.md', 'Docs'], ['php/sh.nexus.json', '{}']]))->install());

    $this->assertLibrary('new script');
    $this->assertStringEqualsFile($this->drupalRoot . '/libraries/nexus/docs/README.md', 'Docs');
    $this->assertCount(1, $this->requests);
    $this->assertSame(NexusLibrary::ARCHIVE_URL, (string) $this->requests[0]['request']->getUri());
    $this->assertSame(['https'], $this->requests[0]['options']['allow_redirects']['protocols']);
    $this->assertSame(120, $this->requests[0]['options']['timeout']);
    $this->assertSame(10, $this->requests[0]['options']['connect_timeout']);
    $this->assertFalse($this->requests[0]['options']['decode_content']);
  }

  /**
   * Tests a site that has no libraries directory.
   */
  public function testInstallCreatesLibraries(): void {
    rmdir($this->drupalRoot . '/libraries');

    $this->installer(static::release())->install();

    $this->assertLibrary('new script');
  }

  /**
   * Tests that a failure removes the libraries directory that it created.
   */
  public function testFailureRemovesCreatedLibraries(): void {
    rmdir($this->drupalRoot . '/libraries');

    $this->assertFailure('It has no dist/nexus.css file.', $this->installer(static::archive([['dist/nexus.js']])));

    $this->assertDirectoryDoesNotExist($this->drupalRoot . '/libraries');
  }

  /**
   * Tests that an HTTPS redirect is followed without its body.
   */
  public function testRedirect(): void {
    $archive = static::release();
    $client = $this->client([new Response(302, ['Location' => 'https://assets.example.com/nexus'], 'Moved'), new Response(200, [], $archive)]);

    (new NexusLibraryInstaller($this->drupalRoot, $client, digest: hash('sha256', $archive)))->install();

    $this->assertLibrary('new script');
  }

  /**
   * Tests that an existing library stays without the replace option.
   */
  public function testExistingLibrary(): void {
    $this->createLibrary();

    $this->assertFailure('Use the --replace option', $this->installer(static::release()));

    $this->assertLibrary('old script');
    $this->assertCount(0, $this->requests);
  }

  /**
   * Tests that the replace option removes every old file.
   */
  public function testReplace(): void {
    $this->createLibrary();
    touch($this->drupalRoot . '/libraries/nexus/old.txt');

    $this->installer(static::release())->install(TRUE);

    $this->assertLibrary('new script');
    $this->assertFileDoesNotExist($this->drupalRoot . '/libraries/nexus/old.txt');
  }

  /**
   * Tests that replacing a symbolic link keeps the directory it points to.
   */
  public function testReplaceSymlink(): void {
    mkdir($this->directory . '/checkout');
    file_put_contents($this->directory . '/checkout/source.js', 'source');
    symlink($this->directory . '/checkout', $this->drupalRoot . '/libraries/nexus');

    $this->installer(static::release())->install(TRUE);

    $this->assertLibrary('new script');
    $this->assertFalse(is_link($this->drupalRoot . '/libraries/nexus'));
    $this->assertStringEqualsFile($this->directory . '/checkout/source.js', 'source');
  }

  /**
   * Tests that a broken symbolic link counts as an existing library.
   */
  public function testBrokenSymlink(): void {
    symlink($this->directory . '/missing', $this->drupalRoot . '/libraries/nexus');

    $this->assertFailure('already exists', $this->installer(static::release()));
  }

  /**
   * Tests that a failed download keeps the existing library.
   *
   * @param array<int, mixed> $responses
   *   The responses or exceptions.
   * @param string $expected
   *   A part of the expected message.
   */
  #[DataProvider('dataProviderDownloadFailure')]
  public function testDownloadFailure(array $responses, string $expected): void {
    $this->createLibrary();

    $this->assertFailure($expected, new NexusLibraryInstaller($this->drupalRoot, $this->client($responses)), TRUE);

    $this->assertLibrary('old script');
  }

  /**
   * Provides data for testing a failed download.
   */
  public static function dataProviderDownloadFailure(): array {
    $redirect = new Response(302, ['Location' => 'https://assets.example.com/nexus']);

    return [
      'no connection' => [[new ConnectException('Connection refused', new Request('GET', NexusLibrary::ARCHIVE_URL))], 'Connection refused'],
      'not found' => [[new Response(404, [], 'Not found')], 'HTTP status 404'],
      'redirect without a location' => [[new Response(302)], 'HTTP status 302'],
      'redirect to HTTP' => [[new Response(302, ['Location' => 'http://assets.example.com/nexus'])], 'Could not download'],
      'too many redirects' => [[$redirect, $redirect, $redirect, $redirect], 'Could not download'],
      'too large' => [[new Response(200, [], str_repeat('a', 10 * 1024 * 1024 + 1))], 'larger than 10485760 bytes'],
      'checksum mismatch' => [[new Response(200, [], static::release())], 'The checksum of'],
      'empty body' => [[new Response(200)], 'The checksum of'],
    ];
  }

  /**
   * Tests that an unusable archive keeps the existing library.
   *
   * @param string $archive
   *   The archive.
   * @param string $expected
   *   A part of the expected message.
   */
  #[DataProvider('dataProviderArchiveFailure')]
  public function testArchiveFailure(string $archive, string $expected): void {
    $this->createLibrary();

    $this->assertFailure($expected, $this->installer($archive), TRUE);

    $this->assertLibrary('old script');
    $this->assertSame(['web'], array_values(array_diff(scandir($this->directory) ?: [], ['.', '..'])));
  }

  /**
   * Provides data for testing an unusable archive.
   */
  public static function dataProviderArchiveFailure(): array {
    return [
      'not gzip' => ['text', 'not a gzip file'],
      'expands too far' => [(string) gzencode(str_repeat("\0", 20 * 1024 * 1024 + 1)), 'expands to more than 20971520 bytes'],
      'not tar' => [(string) gzencode(str_repeat('text', 200)), 'not a complete tar file'],
      'truncated' => [(string) gzencode(substr((string) gzdecode(static::release([['big.txt', str_repeat('a', 2048)]])), 0, -2048)), 'invalid size'],
      'no end marker' => [(string) gzencode(substr((string) gzdecode(static::release()), 0, -1024)), 'not a complete tar file'],
      'nested gzip' => [(string) gzencode(static::release()), 'not a complete tar file'],
      'negative size' => [static::release([['dist/a.js', '', '0', '', str_repeat("\xff", 10) . "\xfe\x00"]]), 'invalid size'],
      'base-256 size' => [static::release([['dist/a.js', '', '0', '', "\x80" . str_repeat("\0", 6) . "\x7f\xff\xff\xff\xff"]]), 'invalid size'],
      'size past the end' => [static::release([['dist/a.js', 'x', '0', '', '77777777777']]), 'invalid size'],
      'directory with a size' => [static::release([['docs/', 'x', '5']]), 'invalid size'],
      'no entries' => [static::archive([]), 'It has no dist/nexus'],
      'missing stylesheet' => [static::archive([['dist/nexus.js']]), 'It has no dist/nexus.css file.'],
      'extra top directory' => [static::archive([['nexus/dist/nexus.js'], ['nexus/dist/nexus.css']]), 'It has no dist/nexus'],
      'parent directory' => [static::release([['../../../escaped.js', 'x']]), 'unsafe path'],
      'nested parent directory' => [static::release([['dist/../../../../escaped.js', 'x']]), 'unsafe path'],
      'parent directory at the end' => [static::release([['dist/..', '', '5']]), 'unsafe path'],
      'current directory' => [static::release([['./escaped.js', 'x']]), 'unsafe path'],
      'absolute path' => [static::release([['/escaped.js', 'x']]), 'unsafe path'],
      'backslash' => [static::release([['dist\\escaped.js', 'x']]), 'unsafe path'],
      'stream wrapper' => [static::release([['phar://escaped.js', 'x']]), 'unsafe path'],
      'drive letter' => [static::release([['C:escaped.js', 'x']]), 'unsafe path'],
      'control character' => [static::release([["a\x1b[31m/../../x.js", 'x']]), 'The entry "a\u001b[31m\/..\/..\/x.js" has an unsafe path.'],
      'invalid UTF-8' => [static::release([["dist/\xff.js", 'x']]), 'The entry "dist\/\ufffd.js" has an unsafe path.'],
      'dotfile' => [static::release([['.htaccess', 'x']]), 'unsafe path'],
      'file in a hidden directory' => [static::release([['.git/a.js', 'x']]), 'unsafe path'],
      'PHP file' => [static::release([['dist/x.php', 'x']]), 'file type that is not allowed'],
      'PHP file in upper case' => [static::release([['dist/x.PHP', 'x']]), 'file type that is not allowed'],
      'PHP extension before the last one' => [static::release([['dist/x.php.txt', 'x']]), 'file type that is not allowed'],
      'PHP extension before the last one in upper case' => [static::release([['dist/x.PHP8.txt', 'x']]), 'file type that is not allowed'],
      'PHP extension in a parent directory' => [static::release([['x.php/a.js', 'x']]), 'file type that is not allowed'],
      'PHP extension in a directory' => [static::release([['x.php/', '', '5']]), 'file type that is not allowed'],
      'file with no extension' => [static::release([['LICENSE', 'x']]), 'file type that is not allowed'],
      'symbolic link' => [static::release([['dist/link', '', '2', '../../../..']]), 'not a file or a directory'],
      'hard link' => [static::release([['dist/link', '', '1', 'dist/nexus.js']]), 'not a file or a directory'],
      'device' => [static::release([['dist/device', '', '3']]), 'not a file or a directory'],
      'too many entries' => [static::release(array_fill(0, 1000, ['file.txt'])), 'more than 1000 entries'],
    ];
  }

  /**
   * Tests a path that continues in the prefix field of the header.
   */
  public function testLongPath(): void {
    $archive = (string) gzencode(substr_replace((string) gzdecode(static::release()), '../..', 345, 5));

    $this->assertFailure('is too long', $this->installer($archive));
  }

  /**
   * Tests a directory that the user cannot write to.
   *
   * @param string $read_only
   *   The directory without write access, relative to the Drupal root.
   * @param bool $has_libraries
   *   Whether the libraries directory exists.
   */
  #[DataProvider('dataProviderReadOnlyDirectory')]
  public function testReadOnlyDirectory(string $read_only, bool $has_libraries): void {
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
      $this->markTestSkipped('The root user can write to every directory.');
    }

    if (!$has_libraries) {
      rmdir($this->drupalRoot . '/libraries');
    }

    chmod($this->drupalRoot . $read_only, 0555);

    $this->assertFailure($this->drupalRoot . $read_only . ' is not a directory that the current user can write to.', $this->installer(static::release()));

    $this->assertCount(0, $this->requests);
  }

  /**
   * Provides data for testing a directory without write access.
   */
  public static function dataProviderReadOnlyDirectory(): array {
    return [
      'libraries directory' => ['/libraries', TRUE],
      'Drupal root, with no libraries directory' => ['', FALSE],
    ];
  }

  /**
   * Tests a file in place of the libraries directory.
   */
  public function testLibrariesIsFile(): void {
    rmdir($this->drupalRoot . '/libraries');
    touch($this->drupalRoot . '/libraries');

    $this->assertFailure('is not a directory', $this->installer(static::release()));

    unlink($this->drupalRoot . '/libraries');
  }

  /**
   * Tests that a full disk keeps the existing library.
   */
  public function testWriteFailure(): void {
    $this->createLibrary();
    $filesystem = new class() extends Filesystem {

      /**
       * {@inheritdoc}
       */
      public function dumpFile(string $filename, $content): void {
        throw new IOException('No space left on device.');
      }

    };

    $this->assertFailure('No space left on device.', $this->installer(static::release(), $filesystem), TRUE);

    $this->assertLibrary('old script');
  }

  /**
   * Tests that an error other than an exception still triggers the cleanup.
   */
  public function testErrorCleanup(): void {
    $this->createLibrary();
    $filesystem = new class() extends Filesystem {

      /**
       * {@inheritdoc}
       */
      public function dumpFile(string $filename, $content): void {
        throw new \TypeError('Wrong type.');
      }

    };

    $this->assertFailure('Wrong type.', $this->installer(static::release(), $filesystem), TRUE);

    $this->assertLibrary('old script');
  }

  /**
   * Tests temporary files that cannot be deleted.
   */
  public function testCleanupFailure(): void {
    $this->createLibrary();
    $filesystem = new class() extends Filesystem {

      /**
       * {@inheritdoc}
       *
       * @param string|iterable<string> $files
       *   The files.
       */
      public function remove(string|iterable $files): void {
        throw new IOException('Permission denied.');
      }

    };

    $leftover = $this->installer(static::release(), $filesystem)->install(TRUE);

    $this->assertNotNull($leftover);
    $this->assertStringEqualsFile($leftover . '/old/dist/nexus.js', 'old script');
    $this->assertStringEqualsFile($this->drupalRoot . '/libraries/nexus/dist/nexus.js', 'new script');

    $this->assertFailure('could not be deleted. Delete it by hand.', $this->installer(static::archive([]), $filesystem), TRUE);
  }

  /**
   * Tests a library that another process adds during the download.
   */
  public function testLibraryAppearsDuringDownload(): void {
    $archive = static::release();
    $library = $this->drupalRoot . '/libraries/nexus';
    $client = $this->client([
      static function () use ($archive, $library): Response {
        mkdir($library);
        file_put_contents($library . '/other.txt', 'other');

        return new Response(200, [], $archive);
      },
    ]);

    $this->assertFailure('already exists', new NexusLibraryInstaller($this->drupalRoot, $client, digest: hash('sha256', $archive)));

    $this->assertStringEqualsFile($library . '/other.txt', 'other');
    $this->assertSame(['.', '..', 'nexus'], scandir($this->drupalRoot . '/libraries'));
  }

  /**
   * Tests that file modes ignore the archive and the umask.
   *
   * @param int $umask
   *   The umask of the process.
   */
  #[DataProvider('dataProviderModes')]
  public function testModes(int $umask): void {
    rmdir($this->drupalRoot . '/libraries');
    $archive = static::release([['docs/', '', '5', '', NULL, '0000700'], ['docs/a.md', 'x', '0', '', NULL, '0006777']]);

    $installer = new class($this->drupalRoot, $this->client([new Response(200, [], $archive)]), new Filesystem(), hash('sha256', $archive)) extends NexusLibraryInstaller {

      /**
       * The mode of the temporary directory before the move.
       */
      public ?int $stagingMode = NULL;

      /**
       * {@inheritdoc}
       */
      protected function move(string $source, string $target): bool {
        $this->stagingMode ??= fileperms(dirname($source)) & 07777;

        return parent::move($source, $target);
      }

    };

    $original_umask = umask($umask);

    try {
      $installer->install();
    }
    finally {
      umask($original_umask);
    }

    $this->assertSame(0700, $installer->stagingMode);

    $modes = ['' => 0755, '/nexus' => 0755, '/nexus/docs' => 0755, '/nexus/dist' => 0755, '/nexus/docs/a.md' => 0644, '/nexus/dist/nexus.js' => 0644];

    foreach ($modes as $path => $mode) {
      $this->assertSame($mode, fileperms($this->drupalRoot . '/libraries' . $path) & 07777, $path);
    }
  }

  /**
   * Provides data for testing file modes.
   */
  public static function dataProviderModes(): array {
    return [
      'umask that keeps every permission' => [0],
      'umask that keeps the permissions of the owner' => [0077],
    ];
  }

  /**
   * Tests that messages hold no control characters.
   */
  public function testMessageControlCharacters(): void {
    $client = $this->client([new ConnectException("Failed \x1b[31m\x07\xc2\x9b\xff", new Request('GET', NexusLibrary::ARCHIVE_URL))]);

    $this->assertFailure('Failed ?[31m???', new NexusLibraryInstaller($this->drupalRoot, $client));
  }

  /**
   * Tests that a failed move restores the existing library.
   *
   * @param array<int, int> $failures
   *   The positions of the moves that fail.
   * @param string $expected
   *   A part of the expected message.
   * @param bool $restored
   *   Whether the old library is expected in its place.
   */
  #[DataProvider('dataProviderMoveFailure')]
  public function testMoveFailure(array $failures, string $expected, bool $restored): void {
    $this->createLibrary();
    $archive = static::release();

    $installer = new class($failures, $this->drupalRoot, $this->client([new Response(200, [], $archive)]), hash('sha256', $archive)) extends NexusLibraryInstaller {

      /**
       * The number of moves so far.
       */
      protected int $moves = 0;

      /**
       * Constructs the installer.
       *
       * @param array<int, int> $failures
       *   The positions of the moves that fail.
       * @param string $root
       *   The Drupal root.
       * @param \GuzzleHttp\ClientInterface $client
       *   The HTTP client.
       * @param string $digest
       *   The digest of the archive.
       */
      public function __construct(
        protected array $failures,
        string $root,
        $client,
        string $digest,
      ) {
        parent::__construct($root, $client, digest: $digest);
      }

      /**
       * {@inheritdoc}
       */
      protected function move(string $source, string $target): bool {
        return !in_array(++$this->moves, $this->failures, TRUE) && parent::move($source, $target);
      }

    };

    $this->assertFailure($expected, $installer, TRUE);

    if ($restored) {
      $this->assertLibrary('old script');

      return;
    }

    $backups = glob($this->drupalRoot . '/libraries/.nexus-*/old/dist/nexus.js') ?: [];
    $this->assertCount(1, $backups);
    $this->assertStringEqualsFile($backups[0], 'old script');
  }

  /**
   * Provides data for testing a failed move.
   */
  public static function dataProviderMoveFailure(): array {
    return [
      'old library' => [[1], 'could not be moved, so it was not replaced', TRUE],
      'new library' => [[2], 'The new library could not be moved', TRUE],
      'new library and the restore' => [[2, 3], 'The previous library could not be moved back.', FALSE],
    ];
  }

  /**
   * Creates an installer that downloads and trusts the given archive.
   */
  protected function installer(string $archive, Filesystem $filesystem = new Filesystem()): NexusLibraryInstaller {
    return new NexusLibraryInstaller($this->drupalRoot, $this->client([new Response(200, [], $archive)]), $filesystem, hash('sha256', $archive));
  }

  /**
   * Creates an existing library.
   */
  protected function createLibrary(): void {
    mkdir($this->drupalRoot . '/libraries/nexus/dist', 0777, TRUE);
    file_put_contents($this->drupalRoot . '/libraries/nexus/dist/nexus.js', 'old script');
  }

  /**
   * Asserts which library is installed and that no temporary files are left.
   */
  protected function assertLibrary(string $script): void {
    $this->assertStringEqualsFile($this->drupalRoot . '/libraries/nexus/dist/nexus.js', $script);
    $this->assertSame(['.', '..', 'nexus'], scandir($this->drupalRoot . '/libraries'));
  }

  /**
   * Asserts that the installation fails with a message.
   */
  protected function assertFailure(string $expected, NexusLibraryInstaller $installer, bool $replace = FALSE): void {
    try {
      $installer->install($replace);
    }
    catch (NexusLibraryException $exception) {
      $this->assertStringContainsString($expected, $exception->getMessage());

      return;
    }

    $this->fail('The installation did not fail.');
  }

}
