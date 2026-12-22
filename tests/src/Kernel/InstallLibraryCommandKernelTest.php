<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Kernel;

use Drupal\drexus\Command\InstallLibraryCommand;
use Drupal\drexus\Drush\Commands\InstallLibraryCommand as DrushInstallLibraryCommand;
use Drupal\drexus\NexusLibrary;
use Drupal\drexus\NexusLibraryInstaller;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\drexus\Traits\NexusArchiveTrait;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests the command that installs the Nexus library.
 */
#[CoversClass(InstallLibraryCommand::class)]
#[CoversClass(DrushInstallLibraryCommand::class)]
#[Group('drexus')]
#[RunTestsInSeparateProcesses]
class InstallLibraryCommandKernelTest extends KernelTestBase {

  use NexusArchiveTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['drexus'];

  /**
   * Tests the exit code and the output, with and without the option.
   */
  public function testCommand(): void {
    $archive = static::release();
    $root = $this->siteDirectory . '/web';
    mkdir($root);
    $installer = new NexusLibraryInstaller($root, $this->client([new Response(200, [], $archive), new Response(200, [], $archive)]), new Filesystem(), hash('sha256', $archive));
    $this->container->set(NexusLibraryInstaller::class, $installer);

    $tester = $this->tester(DrushInstallLibraryCommand::create($this->container));

    $this->assertSame(Command::SUCCESS, $tester->execute([]));
    $this->assertStringContainsString('Installed Nexus ' . NexusLibrary::VERSION, $tester->getDisplay());
    $this->assertStringEqualsFile($root . '/libraries/nexus/dist/nexus.js', 'new script');

    $this->assertSame(Command::FAILURE, $tester->execute([]));
    $this->assertStringContainsString('--replace', $tester->getDisplay());

    $this->assertSame(Command::SUCCESS, $tester->execute(['--replace' => TRUE]));
  }

  /**
   * Tests the warning about temporary files after an installation.
   */
  public function testLeftover(): void {
    $installer = $this->createMock(NexusLibraryInstaller::class);
    $installer->expects($this->once())->method('install')->with(TRUE)->willReturn('/libraries/.nexus-1');

    $tester = $this->tester(new InstallLibraryCommand($installer));

    $this->assertSame(Command::SUCCESS, $tester->execute(['--replace' => TRUE]));
    $this->assertStringContainsString('Installed Nexus', $tester->getDisplay());
    $this->assertStringContainsString('/libraries/.nexus-1 could not be deleted', $tester->getDisplay());
  }

  /**
   * Tests that the command uses the HTTP client of the site.
   */
  public function testContainer(): void {
    $this->container->set('http_client', $this->client([new Response(404)]));

    // Drupal core registers the command that its own console runs.
    $command = $this->container->get(InstallLibraryCommand::class);
    $this->assertInstanceOf(InstallLibraryCommand::class, $command);

    $tester = $this->tester($command);

    // The option gets past the library of the development build.
    $this->assertSame(Command::FAILURE, $tester->execute(['--replace' => TRUE]));
    $this->assertStringContainsString('HTTP status 404', $tester->getDisplay());
    $this->assertCount(1, $this->requests);
  }

  /**
   * Creates a tester for a command.
   */
  protected function tester(InstallLibraryCommand $command): CommandTester {
    $console_command = new Command(NULL, $command);
    $this->assertSame('drexus:install-library', $console_command->getName());

    return new CommandTester($console_command);
  }

}
