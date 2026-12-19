<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Kernel;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\drexus\Form\DrexusForm;

/**
 * Tests the DrexusForm class.
 */
#[Group('drexus')]
#[RunTestsInSeparateProcesses]
class DrexusFormKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['drexus'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->config('drexus.settings')
      ->set('text', 'Saved text.')
      ->save();
  }

  /**
   * Tests that the form shows the saved text.
   */
  public function testBuildForm(): void {
    $form = $this->container->get('form_builder')->getForm(DrexusForm::class);

    $this->assertEquals('drexus_settings_form', $form['#form_id']);
    $this->assertEquals('textarea', $form['text']['#type']);
    $this->assertEquals('Saved text.', $form['text']['#default_value']);
  }

  /**
   * Tests that submitting the form saves the text.
   */
  public function testSubmitForm(): void {
    $form_state = (new FormState())->setValues(['text' => 'Submitted text.']);

    $this->container->get('form_builder')->submitForm(DrexusForm::class, $form_state);

    $this->assertEquals([], $form_state->getErrors());
    $this->assertEquals('Submitted text.', $this->config('drexus.settings')->get('text'));
  }

}
