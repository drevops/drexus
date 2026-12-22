<?php

declare(strict_types=1);

namespace Drupal\drexus;

use Drupal\Core\Archiver\ArchiveTar;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Symfony\Component\Filesystem\Exception\IOException;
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
   * @throws \Drupal\drexus\NexusLibraryException
   *   When the library was not installed, or when temporary files are left.
   */
  public function install(bool $replace = FALSE): void {
    $target = $this->root . '/' . NexusLibrary::DIRECTORY;
    $libraries = dirname($target);

    if (!$this->hasZlib()) {
      throw new NexusLibraryException('PHP needs the zlib extension to extract the Nexus archive.');
    }

    if (!$replace && $this->exists($target)) {
      throw new NexusLibraryException(sprintf('%s already exists. Use the --replace option to replace it with Nexus %s.', $target, NexusLibrary::VERSION));
    }

    $has_libraries = $this->exists($libraries);
    $writable = $has_libraries ? $libraries : $this->root;

    if (!is_dir($writable) || !is_writable($writable)) {
      throw new NexusLibraryException(sprintf('%s is not a directory that the current user can write to.', $writable));
    }

    $archive = $this->download();
    $staging = $libraries . '/.nexus-' . bin2hex(random_bytes(8));
    $backup = $staging . '/old';
    $problems = [];

    try {
      $this->filesystem->mkdir($libraries);
      // Keep the web server out of the files until they are complete.
      $this->filesystem->mkdir($staging, 0700);
      $this->swap($this->extract($archive, $staging), $target, $backup);
    }
    catch (NexusLibraryException | IOException $exception) {
      $problems[] = $exception->getMessage();
    }

    if ($this->exists($backup) && !$this->exists($target)) {
      $problems[] = sprintf('The previous library could not be moved back. Move it from %s to %s.', $backup, $target);
    }
    else {
      try {
        $this->filesystem->remove($staging);
      }
      catch (IOException) {
        $problems[] = sprintf('%s could not be deleted. Delete it by hand.', $staging);
      }
    }

    if ($problems !== []) {
      if (!$has_libraries) {
        // Fails, as it should, when the directory is not empty.
        @rmdir($libraries);
      }

      throw new NexusLibraryException(implode(' ', $problems));
    }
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

    $path = $staging . '/nexus.tar';
    $directory = $staging . '/new';
    $this->filesystem->dumpFile($path, $tar);
    $this->filesystem->mkdir($directory);

    try {
      $reader = new ArchiveTar($path);
      $entries = $reader->listContent();
      $problem = is_array($entries) ? $this->entriesProblem($entries) : 'It could not be read.';

      // Entries are checked before the first one is written.
      if ($problem === NULL && !$reader->extract($directory, FALSE, FALSE)) {
        $problem = 'It could not be extracted.';
      }
    }
    catch (\Exception $exception) {
      $problem = $exception->getMessage();
    }

    foreach ($problem === NULL ? NexusLibrary::FILES : [] as $file) {
      if (!is_file($directory . '/' . $file)) {
        $problem = sprintf('It has no %s file.', $file);
      }
    }

    if ($problem !== NULL) {
      throw new NexusLibraryException('The Nexus archive cannot be used. ' . $problem);
    }

    return $directory;
  }

  /**
   * Finds the reason to reject the entries of an archive.
   *
   * @param array<int, array<string, mixed>> $entries
   *   The entries, as ArchiveTar::listContent() returns them.
   *
   * @return string|null
   *   The reason, or NULL when every entry is safe to extract.
   */
  protected function entriesProblem(array $entries): ?string {
    if (count($entries) > self::MAX_ENTRIES) {
      return sprintf('It has more than %d entries.', self::MAX_ENTRIES);
    }

    foreach ($entries as $entry) {
      $name = $entry['filename'];

      // An empty type is a file in the oldest tar format.
      if (!in_array($entry['typeflag'], ['', '0', '5'], TRUE)) {
        return sprintf('The entry %s is not a file or a directory.', json_encode($name));
      }

      $segments = explode('/', preg_replace('#/$#D', '', $name) ?? '');

      if (array_intersect($segments, ['', '.', '..']) !== [] || preg_match('/[\\\\:\x00-\x1f\x7f]/', $name) !== 0) {
        return sprintf('The entry %s has an unsafe path.', json_encode($name));
      }
    }

    return NULL;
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
   */
  protected function swap(string $source, string $target, string $backup): void {
    $replaced = $this->exists($target);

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
   * Checks whether PHP can decompress the archive.
   */
  protected function hasZlib(): bool {
    return extension_loaded('zlib');
  }

}
