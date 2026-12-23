<?php

declare(strict_types=1);

namespace Drupal\drexus\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\drexus\DiagramLayout;

/**
 * Removes the saved layout of the diagram.
 */
class ResetLayoutForm extends ConfirmFormBase {

  /**
   * Constructs a ResetLayoutForm.
   *
   * @param \Drupal\drexus\DiagramLayout $diagramLayout
   *   The saved layout.
   */
  public function __construct(protected DiagramLayout $diagramLayout) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'drexus_reset_layout';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->t('Are you sure you want to reset the layout of the diagram?');
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    return $this->t('Nexus then arranges the diagram for everyone. This action cannot be undone.');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Reset layout');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return Url::fromRoute('drexus.diagram');
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->diagramLayout->reset();
    $this->messenger()->addStatus($this->t('The layout of the diagram has been reset.'));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
