<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Traits;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;

/**
 * Builds release archives and HTTP clients that never use the network.
 */
trait NexusArchiveTrait {

  /**
   * The requests that the client sent, with their options.
   *
   * @var \ArrayObject<int, array{request: \Psr\Http\Message\RequestInterface, response: \Psr\Http\Message\ResponseInterface|null, error: mixed, options: array<mixed>}>
   */
  protected \ArrayObject $requests;

  /**
   * Builds a gzip-compressed tar archive.
   *
   * @param array<int, array{0: string, 1?: string, 2?: string, 3?: string, 4?: string|null, 5?: string}> $entries
   *   The name, content, type, link target, 12-byte size field and mode of each
   *   entry.
   */
  protected static function archive(array $entries): string {
    $tar = '';

    foreach ($entries as $entry) {
      [$name, $content, $type, $link, $size, $mode] = $entry + ['', '', '0', '', NULL, '0000644'];
      $header = pack('a100a8a8a8a12a12a8a1a100a6a2a32a32a8a8a155a12', $name, $mode, '0000000', '0000000', $size ?? sprintf('%011o', strlen($content)), '00000000000', '        ', $type, $link, 'ustar', '00', '', '', '', '', '', '');
      $checksum = sprintf("%06o\0 ", array_sum(array_map(ord(...), str_split($header))));
      $tar .= substr_replace($header, $checksum, 148, 8) . $content . str_repeat("\0", (512 - strlen($content) % 512) % 512);
    }

    return (string) gzencode($tar . str_repeat("\0", 1024));
  }

  /**
   * Builds an archive with the files that Drexus needs.
   *
   * @param array<int, array{0: string, 1?: string, 2?: string, 3?: string, 4?: string|null, 5?: string}> $extra
   *   More entries.
   */
  protected static function release(array $extra = []): string {
    return static::archive([['dist/', '', '5'], ['dist/nexus.js', 'new script'], ['dist/nexus.css', 'new style'], ...$extra]);
  }

  /**
   * Creates a client that returns the given responses.
   *
   * @param array<int, mixed> $responses
   *   The responses or exceptions.
   */
  protected function client(array $responses): Client {
    $stack = HandlerStack::create(new MockHandler($responses));
    $this->requests = new \ArrayObject();
    $requests = $this->requests;
    $stack->push(Middleware::history($requests));

    return new Client(['handler' => $stack]);
  }

}
