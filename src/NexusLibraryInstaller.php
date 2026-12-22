<?php

declare(strict_types=1);

namespace Drupal\drexus;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Installs the pinned Nexus release into the libraries directory.
 */
class NexusLibraryInstaller {

  /**
   * The largest archive that is downloaded, in bytes.
   */
  protected const MAX_DOWNLOAD_SIZE = 10 * 1024 * 1024;

  /**
   * The largest archive after decompression, in bytes.
   */
  protected const MAX_EXPANDED_SIZE = 20 * 1024 * 1024;

  /**
   * The highest number of files and directories in the archive.
   */
  protected const MAX_ENTRIES = 1000;

  /**
   * Constructs a NexusLibraryInstaller.
   *
   * @param string $root
   *   The Drupal root.
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client.
   * @param \Symfony\Component\Filesystem\Filesystem $filesystem
   *   The file system. The recursive delete of Drupal's own file system service
   *   follows symbolic links, and an existing library can be one.
   * @param string $digest
   *   The expected SHA-256 digest of the archive.
   */
  public function __construct(
    protected string $root,
    protected ClientInterface $httpClient,
    protected Filesystem $filesystem = new Filesystem(),
    protected string $digest = NexusLibrary::SHA256,
  ) {}

  /**
   * Installs the library.
   *
   * @param bool $replace
   *   Whether to replace an existing library.
   *
   * @return string|null
   *   The temporary directory that could not be deleted after the installation,
   *   or NULL when no temporary files are left.
   *
   * @throws \Drupal\drexus\NexusLibraryException
   *   When the library was not installed.
   */
  public function install(bool $replace = FALSE): ?string {
    $target = $this->root . '/' . NexusLibrary::DIRECTORY;
    $libraries = dirname($target);

    if (!$replace && $this->exists($target)) {
      throw $this->existsException($target);
    }

    $has_libraries = $this->exists($libraries);
    $writable = $has_libraries ? $libraries : $this->root;

    if (!is_dir($writable) || !is_writable($writable)) {
      throw new NexusLibraryException(sprintf('%s is not a directory that the current user can write to.', $writable));
    }

    $archive = $this->download();
    $staging = $libraries . '/.nexus-' . bin2hex(random_bytes(8));
    $backup = $staging . '/old';
    $problem = NULL;
    $leftover = NULL;

    try {
      if (!$has_libraries) {
        $this->filesystem->mkdir($libraries);
        $this->filesystem->chmod($libraries, 0755);
      }

      // Keep the web server out of the files until they are complete.
      $this->filesystem->mkdir($staging, 0700);
      $this->swap($this->extract($archive, $staging), $target, $backup, $replace);
    }
    catch (\Throwable $throwable) {
      $problem = $throwable->getMessage();
    }
    finally {
      // After a failure, the backup is the only copy of the old library.
      if ($problem !== NULL && $this->exists($backup)) {
        $problem .= sprintf(' The previous library could not be moved back. Move it from %s to %s.', $backup, $target);
      }
      else {
        $leftover = $this->cleanUp($staging);
      }
    }

    if ($problem === NULL) {
      return $leftover;
    }

    if (!$has_libraries) {
      // Fails, as it should, when the directory is not empty.
      @rmdir($libraries);
    }

    throw new NexusLibraryException($problem . ($leftover === NULL ? '' : sprintf(' %s could not be deleted. Delete it by hand.', $leftover)));
  }

  /**
   * Deletes the temporary directory.
   *
   * @param string $staging
   *   The temporary directory.
   *
   * @return string|null
   *   The directory when it could not be deleted, or NULL.
   */
  protected function cleanUp(string $staging): ?string {
    try {
      $this->filesystem->remove($staging);
    }
    catch (\Throwable) {
      return $staging;
    }

    return NULL;
  }

  /**
   * Downloads the archive and checks its digest.
   *
   * @return string
   *   The archive. It stays in memory, so unverified data never reaches the
   *   disk.
   */
  protected function download(): string {
    $archive = '';
    $too_large = FALSE;

    $sink = FnStream::decorate(Utils::streamFor(''), [
      'write' => static function (string $chunk) use (&$archive, &$too_large): int {
        if (strlen($archive) + strlen($chunk) > self::MAX_DOWNLOAD_SIZE) {
          $too_large = TRUE;

          // A short write makes the HTTP client stop the transfer.
          return 0;
        }

        $archive .= $chunk;

        return strlen($chunk);
      },
    ]);

    $reason = NULL;

    try {
      $status = $this->httpClient->request('GET', NexusLibrary::ARCHIVE_URL, [
        'allow_redirects' => [
          'max' => 3,
          'protocols' => ['https'],
          // The body of a redirect goes to the same sink.
          'on_redirect' => static function () use (&$archive): void {
            $archive = '';
          },
        ],
        'connect_timeout' => 10,
        'timeout' => 120,
        // The digest covers the bytes of the release file itself.
        'decode_content' => FALSE,
        'http_errors' => FALSE,
        'sink' => $sink,
      ])->getStatusCode();

      if ($status !== 200) {
        $reason = sprintf('The server responded with HTTP status %d.', $status);
      }
    }
    catch (\Exception $exception) {
      $reason = $exception->getMessage();
    }

    if ($too_large) {
      $reason = sprintf('The file is larger than %d bytes.', self::MAX_DOWNLOAD_SIZE);
    }

    if ($reason !== NULL) {
      throw new NexusLibraryException(sprintf('Could not download %s. %s', NexusLibrary::ARCHIVE_URL, $reason));
    }

    $digest = hash('sha256', $archive);

    if (!hash_equals($this->digest, $digest)) {
      throw new NexusLibraryException(sprintf('The checksum of %s does not match. Expected SHA-256 %s, got %s. Nothing was installed.', NexusLibrary::ARCHIVE_URL, $this->digest, $digest));
    }

    return $archive;
  }

  /**
   * Extracts the archive.
   *
   * @param string $archive
   *   The verified archive.
   * @param string $staging
   *   The temporary directory.
   *
   * @return string
   *   The directory that holds the extracted library.
   */
  protected function extract(string $archive, string $staging): string {
    $tar = @gzdecode($archive, self::MAX_EXPANDED_SIZE);

    // The limit of gzdecode() is approximate.
    if ($tar === FALSE || strlen($tar) > self::MAX_EXPANDED_SIZE) {
      throw new NexusLibraryException(sprintf('The Nexus archive is not a gzip file, or it expands to more than %d bytes.', self::MAX_EXPANDED_SIZE));
    }

    // Every entry is checked before the first one is written.
    $entries = $this->readEntries($tar);
    $directory = $staging . '/new';
    $files = [];
    $this->filesystem->mkdir($directory);

    foreach ($entries as $name => $content) {
      $path = $directory . '/' . $name;

      if ($content === NULL) {
        $this->filesystem->mkdir($path);

        continue;
      }

      $this->filesystem->dumpFile($path, $content);
      $files[] = $path;
    }

    // Ignore the modes in the archive and the umask.
    $this->filesystem->chmod($directory, 0755, recursive: TRUE);
    $this->filesystem->chmod($files, 0644);

    return $directory;
  }

  /**
   * Reads and checks the entries of a tar archive.
   *
   * The tar libraries for PHP decompress a nested archive without a limit and
   * trust the size in an entry's header, so the headers are read here.
   *
   * @param string $tar
   *   The decompressed archive.
   *
   * @return array<string, string|null>
   *   The content of each file, or NULL for a directory, keyed by path.
   */
  protected function readEntries(string $tar): array {
    $entries = [];
    $count = 0;
    $offset = 0;

    while (($header = substr($tar, $offset, 512)) !== str_repeat("\0", 512)) {
      // A header holds the path at byte 0, the size at 124, the type at 156,
      // the format at 257 and the start of a long path at 345.
      if (strlen($header) < 512 || substr($header, 257, 5) !== 'ustar') {
        throw $this->archiveException('It is not a complete tar file.');
      }

      if (++$count > self::MAX_ENTRIES) {
        throw $this->archiveException(sprintf('It has more than %d entries.', self::MAX_ENTRIES));
      }

      $name = rtrim(substr($header, 0, 100), "\0");
      // Escapes control characters and any byte outside ASCII.
      $label = json_encode($name, JSON_INVALID_UTF8_SUBSTITUTE);
      $is_directory = $header[156] === '5';

      if (!$is_directory && $header[156] !== '0' && $header[156] !== "\0") {
        throw $this->archiveException(sprintf('The entry %s is not a file or a directory.', $label));
      }

      if (trim(substr($header, 345, 155), "\0") !== '') {
        throw $this->archiveException(sprintf('The path of the entry %s is too long.', $label));
      }

      // No part of a path can start with a dot.
      if (preg_match('#^(?:[A-Za-z0-9_-][A-Za-z0-9._-]*/)*[A-Za-z0-9_-][A-Za-z0-9._-]*' . ($is_directory ? '/?' : '') . '$#D', $name) !== 1) {
        throw $this->archiveException(sprintf('The entry %s has an unsafe path.', $label));
      }

      $is_blocked = preg_match('#\.(?:' . implode('|', NexusLibrary::BLOCKED_EXTENSIONS) . ')(?:[./]|$)#Di', $name) !== 0;

      if ($is_blocked || (!$is_directory && !in_array(pathinfo($name, PATHINFO_EXTENSION), NexusLibrary::EXTENSIONS, TRUE))) {
        throw $this->archiveException(sprintf('The entry %s has a file type that is not allowed.', $label));
      }

      // Other formats of the size field can hold a negative number.
      if (preg_match('/^[0-7]{11}[\0 ]$/D', substr($header, 124, 12)) !== 1) {
        throw $this->archiveException(sprintf('The entry %s has an invalid size.', $label));
      }

      $size = (int) octdec(substr($header, 124, 11));
      $offset += 512;

      if ($size > strlen($tar) - $offset || ($is_directory && $size !== 0)) {
        throw $this->archiveException(sprintf('The entry %s has an invalid size.', $label));
      }

      $entries[rtrim($name, '/')] = $is_directory ? NULL : substr($tar, $offset, $size);
      $offset += (int) ceil($size / 512) * 512;
    }

    foreach (NexusLibrary::FILES as $file) {
      if (!isset($entries[$file])) {
        throw $this->archiveException(sprintf('It has no %s file.', $file));
      }
    }

    return $entries;
  }

  /**
   * Puts the new library in place of the existing one.
   *
   * @param string $source
   *   The directory that holds the new library.
   * @param string $target
   *   The library directory.
   * @param string $backup
   *   The path that the existing library is moved to.
   * @param bool $replace
   *   Whether to replace an existing library.
   */
  protected function swap(string $source, string $target, string $backup, bool $replace): void {
    $replaced = $this->exists($target);

    // The library can appear during the download.
    if ($replaced && !$replace) {
      throw $this->existsException($target);
    }

    if ($replaced && !$this->move($target, $backup)) {
      throw new NexusLibraryException(sprintf('%s could not be moved, so it was not replaced.', $target));
    }

    if ($this->move($source, $target)) {
      return;
    }

    if ($replaced) {
      $this->move($backup, $target);
    }

    throw new NexusLibraryException(sprintf('The new library could not be moved to %s.', $target));
  }

  /**
   * Moves a file or directory within a file system.
   *
   * The rename() of Symfony falls back to a copy and a delete, which can stop
   * halfway.
   */
  protected function move(string $source, string $target): bool {
    return @rename($source, $target);
  }

  /**
   * Checks whether a path exists, also as a broken symbolic link.
   */
  protected function exists(string $path): bool {
    return file_exists($path) || is_link($path);
  }

  /**
   * Creates the exception for a library that is already there.
   */
  protected function existsException(string $target): NexusLibraryException {
    return new NexusLibraryException(sprintf('%s already exists. Use the --replace option to replace it with Nexus %s.', $target, NexusLibrary::VERSION));
  }

  /**
   * Creates the exception for an archive that cannot be used.
   */
  protected function archiveException(string $problem): NexusLibraryException {
    return new NexusLibraryException('The Nexus archive cannot be used. ' . $problem);
  }

}
