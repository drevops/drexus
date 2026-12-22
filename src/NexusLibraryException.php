<?php

declare(strict_types=1);

namespace Drupal\drexus;

/**
 * Reports why the Nexus library was not installed.
 */
class NexusLibraryException extends \RuntimeException {

  /**
   * Constructs a NexusLibraryException.
   *
   * @param string $message
   *   The message. It can hold text from the archive or the server, so control
   *   characters are replaced to keep them out of terminals and logs.
   */
  public function __construct(string $message) {
    parent::__construct(preg_replace('/\p{C}/u', '?', mb_scrub($message, 'UTF-8')) ?? '');
  }

}
