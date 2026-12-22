<?php

declare(strict_types=1);

namespace Drupal\drexus\Drush\Commands;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\drexus\Command\InstallLibraryCommand as CoreInstallLibraryCommand;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes the command available in Drush 13.7 and later releases of Drush 13.
 *
 * Drush 13 searches only this namespace, and PHP attributes are not inherited.
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final class InstallLibraryCommand extends CoreInstallLibraryCommand {

  use AutowireTrait;

}
