<?php

declare(strict_types=1);

namespace Drupal\drexus\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\drexus\DiagramLayout;

/**
 * Saves the arrangement of the diagram on the page.
 *
 * The behavior in js/drexus.js fills the hidden value from the diagram when the
 * form is submitted.
 */
class SaveLayoutForm extends FormBase {

  /**
   * Constructs a SaveLayoutForm.
   *
   * @param \Drupal\drexus\DiagramLayout $diagramLayout
   *   The saved layout.
   */
  public function __construct(protected DiagramLayout $diagramLayout) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'drexus_save_layout';
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The form.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attributes']['class'][] = 'drexus-layout';

    $form['help'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('Move the bundles in Edit mode, then save the layout for everyone who can view this diagram.'),
    ];
    $form['layout'] = [
      '#type' => 'hidden',
      '#attributes' => ['data-drexus-layout' => TRUE],
    ];
    $form['actions'] = [
      '#type' => 'actions',
      'save' => [
        '#type' => 'submit',
        '#value' => $this->t('Save layout'),
      ],
      'reset' => [
        '#type' => 'link',
        '#title' => $this->t('Reset layout'),
        '#url' => Url::fromRoute('drexus.reset_layout'),
        '#attributes' => ['class' => ['button']],
        '#access' => $this->diagramLayout->load() !== [],
      ],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $value = $form_state->getValue('layout');
    $layout = is_string($value) ? DiagramLayout::parse($value) : NULL;

    if ($layout === NULL) {
      $form_state->setErrorByName('layout', $this->t('The layout was not saved, because the page sent no valid layout. Wait until the diagram appears, then save again.'));

      return;
    }

    $form_state->set('layout', $layout);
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
    $this->diagramLayout->save($form_state->get('layout'));
    $this->messenger()->addStatus($this->t('The layout of the diagram has been saved.'));
  }

}
