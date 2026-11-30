<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Plugin\WebformHandler;

use Drupal\Core\Form\FormStateInterface;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\webform_handoff\FailureNotice;
use Drupal\webform_handoff\HandoffContext;
use Drupal\webform_handoff\HandoffFinalizer;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Tracks the email handoff of submissions whose results are disabled.
 *
 * @WebformHandler(
 *   id = "handoff",
 *   label = @Translation("Handoff"),
 *   category = @Translation("Notification"),
 *   description = @Translation("Gives each submission a unique reference, tracks whether its emails were actually sent and deletes uploaded files once sent, without storing personal data."),
 *   cardinality = \Drupal\webform\Plugin\WebformHandlerInterface::CARDINALITY_SINGLE,
 *   conditions = FALSE,
 *   results = \Drupal\webform\Plugin\WebformHandlerInterface::RESULTS_IGNORED,
 *   submission = \Drupal\webform\Plugin\WebformHandlerInterface::SUBMISSION_OPTIONAL,
 * )
 */
final class HandoffWebformHandler extends WebformHandlerBase {

  /**
   * The only failure display of the first version.
   */
  public const FAILURE_DISPLAY_INLINE = 'inline';

  /**
   * The handoff context.
   */
  protected HandoffContext $handoffContext;

  /**
   * The handoff finalizer.
   */
  protected HandoffFinalizer $handoffFinalizer;

  /**
   * The failure notice.
   */
  protected FailureNotice $failureNotice;

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->handoffContext = $container->get('webform_handoff.context');
    $instance->handoffFinalizer = $container->get('webform_handoff.finalizer');
    $instance->failureNotice = $container->get('webform_handoff.failure_notice');
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, string>
   *   The default configuration.
   */
  public function defaultConfiguration(): array {
    return [
      'recipient_handler' => '',
      'acknowledgement_handler' => '',
      'failure_display' => self::FAILURE_DISPLAY_INLINE,
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function getSummary(): array {
    $handlers = $this->getEmailHandlerOptions();
    $recipient = $this->stringSetting('recipient_handler');
    $acknowledgement = $this->stringSetting('acknowledgement_handler');
    $items = [
      $this->t('Recipient email: @handler', ['@handler' => $handlers[$recipient] ?? $this->t('not set')]),
      $this->t('Acknowledgement email: @handler', ['@handler' => $handlers[$acknowledgement] ?? $this->t('none')]),
    ];
    if (!$this->hasInlineConfirmation()) {
      $items[] = $this->t('Warning: this handler requires an inline confirmation.');
    }
    return [
      '#theme' => 'item_list',
      '#items' => $items,
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<mixed>
   *   The form.
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $handlers = $this->getEmailHandlerOptions();
    $form['recipient_handler'] = [
      '#type' => 'select',
      '#title' => $this->t('Email handler that sends to the recipient'),
      '#description' => $this->t('The email whose delivery is tracked. If it cannot be sent, the visitor is informed and an alert is sent.'),
      '#options' => $handlers,
      '#empty_option' => $this->t('- Select -'),
      '#required' => TRUE,
      '#default_value' => $this->stringSetting('recipient_handler'),
    ];
    $form['acknowledgement_handler'] = [
      '#type' => 'select',
      '#title' => $this->t('Email handler that sends the acknowledgement'),
      '#description' => $this->t('Optional. Sent only when the recipient email was sent; otherwise the visitor receives a failure email instead.'),
      '#options' => $handlers,
      '#empty_option' => $this->t('- None -'),
      '#default_value' => $this->stringSetting('acknowledgement_handler'),
    ];
    $form['failure_display'] = [
      '#type' => 'select',
      '#title' => $this->t('Failure display'),
      '#options' => [
        self::FAILURE_DISPLAY_INLINE => $this->t('In the inline confirmation'),
      ],
      '#default_value' => self::FAILURE_DISPLAY_INLINE,
      '#required' => TRUE,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state): void {
    parent::validateConfigurationForm($form, $form_state);
    $recipient = $form_state->getValue('recipient_handler');
    $acknowledgement = $form_state->getValue('acknowledgement_handler');
    if ($acknowledgement !== '' && $acknowledgement === $recipient) {
      $form_state->setErrorByName('acknowledgement_handler', $this->t('The acknowledgement must be sent by another email handler than the recipient email.'));
    }
    if (!$this->hasInlineConfirmation()) {
      $form_state->setErrorByName('failure_display', $this->t('This handler requires an inline confirmation. Change the confirmation type of the form first.'));
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    parent::submitConfigurationForm($form, $form_state);
    foreach (array_keys($this->defaultConfiguration()) as $key) {
      $value = $form_state->getValue($key);
      $this->configuration[$key] = is_string($value) ? $value : '';
    }
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(WebformSubmissionInterface $webform_submission): void {
    $this->handoffContext->start(
      $webform_submission,
      $this->stringSetting('recipient_handler'),
      $this->stringSetting('acknowledgement_handler'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * Runs the end of processing: Webform calls this method after the
   * submission has been saved, so after the postSave() method of every
   * handler, whatever their weights.
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   The submission.
   */
  public function confirmForm(array &$form, FormStateInterface $form_state, WebformSubmissionInterface $webform_submission): void {
    $this->handoffFinalizer->finalize($webform_submission);
  }

  /**
   * {@inheritdoc}
   *
   * Replaces the confirmation message by the failure screen when the
   * recipient email of the submission was not sent.
   *
   * @param array<mixed> $variables
   *   The variables of the webform confirmation template.
   */
  public function preprocessConfirmation(array &$variables): void {
    $submission = $variables['webform_submission'] ?? NULL;
    if (!$submission instanceof WebformSubmissionInterface) {
      return;
    }
    $failure = $this->failureNotice->build($submission);
    if ($failure !== NULL) {
      $variables['message'] = $failure;
    }
  }

  /**
   * Returns a string setting of the handler.
   */
  private function stringSetting(string $key): string {
    $value = $this->configuration[$key] ?? '';
    return is_string($value) ? $value : '';
  }

  /**
   * Returns the email handlers of the webform, keyed by handler ID.
   *
   * @return array<string, string>
   *   The handler labels, keyed by handler ID.
   */
  private function getEmailHandlerOptions(): array {
    $options = [];
    foreach ($this->getWebform()->getHandlers('email') as $handler_id => $handler) {
      $options[$handler_id] = $handler->label();
    }
    return $options;
  }

  /**
   * Tells whether the webform uses an inline confirmation.
   */
  private function hasInlineConfirmation(): bool {
    return $this->getWebform()->getSetting('confirmation_type') === WebformInterface::CONFIRMATION_INLINE;
  }

}
