<?php

declare(strict_types=1);

namespace Drupal\drexus\Command;

use Drupal\drexus\NexusLibrary;
use Drupal\drexus\NexusLibraryException;
use Drupal\drexus\NexusLibraryInstaller;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Installs the Nexus library.
 *
 * Drupal core finds commands in this namespace and runs them with "dr".
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
class InstallLibraryCommand {

  /**
   * The name of the command.
   */
  public const NAME = 'drexus:install-library';

  /**
   * The description of the command.
   */
  public const DESCRIPTION = 'Downloads Nexus ' . NexusLibrary::VERSION . ', checks its checksum and installs it into ' . NexusLibrary::DIRECTORY . '.';

  public function __construct(
    protected NexusLibraryInstaller $installer,
  ) {}

  /**
   * Installs the library.
   */
  public function __invoke(InputInterface $input, OutputInterface $output, #[Option('Replace an existing library.')] bool $replace = FALSE): int {
    $io = new SymfonyStyle($input, $output);

    try {
      $leftover = $this->installer->install($replace);
    }
    catch (NexusLibraryException $exception) {
      $io->error(OutputFormatter::escape($exception->getMessage()));

      return Command::FAILURE;
    }

    $io->success(sprintf('Installed Nexus %s into %s.', NexusLibrary::VERSION, NexusLibrary::DIRECTORY));

    if ($leftover !== NULL) {
      $io->warning(OutputFormatter::escape(sprintf('%s could not be deleted. It holds temporary files and, after a replacement, the previous library. Delete it by hand.', $leftover)));
    }

    return Command::SUCCESS;
  }

}
