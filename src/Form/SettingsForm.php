<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Form;

use Drupal\Component\Utility\EmailValidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\State\StateInterface;
use Drupal\webform_handoff\AlertSender;
use Drupal\webform_handoff\Hook\HandoffHooks;
use Drupal\webform_handoff\ReferenceGenerator;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures Webform Handoff.
 *
 * The texts are stored in the module configuration, so that they can be
 * translated. The contact details and the alert recipients are stored in
 * State: they belong to the site and are not exported with the configuration.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * The configuration name.
   */
  private const CONFIG = 'webform_handoff.settings';

  /**
   * Constructs a SettingsForm.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The configuration factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config_manager
   *   The typed configuration manager.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state.
   * @param \Drupal\Component\Utility\EmailValidatorInterface $emailValidator
   *   The email validator.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    protected StateInterface $state,
    protected EmailValidatorInterface $emailValidator,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('state'),
      $container->get('email.validator'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'webform_handoff_settings';
  }

  /**
   * {@inheritdoc}
   *
   * @return list<string>
   *   The configuration names.
   */
  protected function getEditableConfigNames(): array {
    return [self::CONFIG];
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
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $placeholders = $this->t('Available placeholders: @placeholders.', ['@placeholders' => '[reference], [contact], [webform], [date], [nature]']);

    $form['reference'] = [
      '#type' => 'details',
      '#title' => $this->t('References and records'),
      '#open' => TRUE,
    ];
    $form['reference']['reference_prefix'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Reference prefix'),
      '#description' => $this->t('One to eight uppercase letters or digits, for example WH. References look like WH-7K3M-Q9TD.'),
      '#maxlength' => 8,
      '#size' => 10,
      '#required' => TRUE,
      '#config_target' => self::CONFIG . ':reference_prefix',
    ];
    $form['reference']['retention_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Retention period of the records'),
      '#description' => $this->t('Number of days after which the delivery records are deleted by cron. 0 keeps them forever.'),
      '#min' => 0,
      '#step' => 1,
      '#field_suffix' => $this->t('days'),
      '#required' => TRUE,
      '#config_target' => self::CONFIG . ':retention_days',
    ];

    $form['contact'] = [
      '#type' => 'details',
      '#title' => $this->t('Contact and alert'),
      '#open' => TRUE,
    ];
    $form['contact']['contact_details'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Contact details shown to the visitor on failure'),
      '#description' => $this->t('For example a phone number and the opening hours. Shown on the failure screen and in the failure email.'),
      '#rows' => 4,
      '#default_value' => $this->stateString(HandoffHooks::STATE_CONTACT),
    ];
    $form['contact']['alert_recipients'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Alert recipients'),
      '#description' => $this->t('Email addresses that receive the alert when a submission could not be transmitted, separated by commas. The alert contains no personal data.'),
      '#maxlength' => 1024,
      '#default_value' => $this->stateString(AlertSender::STATE_RECIPIENTS),
    ];

    $form['screen'] = [
      '#type' => 'details',
      '#title' => $this->t('Failure screen'),
    ];
    $form['screen']['failure_screen_title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Title'),
      '#config_target' => self::CONFIG . ':failure_screen_title',
    ];
    $form['screen']['failure_screen_message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Message'),
      '#description' => $this->t('Plain text. The reference and the contact details are shown with it.'),
      '#config_target' => self::CONFIG . ':failure_screen_message',
    ];

    $form['visitor'] = [
      '#type' => 'details',
      '#title' => $this->t('Failure email to the visitor'),
    ];
    $form['visitor']['visitor_failure_subject'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Subject'),
      '#config_target' => self::CONFIG . ':visitor_failure_subject',
    ];
    $form['visitor']['visitor_failure_body'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Body'),
      '#description' => $placeholders,
      '#rows' => 8,
      '#config_target' => self::CONFIG . ':visitor_failure_body',
    ];

    $form['alert'] = [
      '#type' => 'details',
      '#title' => $this->t('Alert to the site owner'),
    ];
    $form['alert']['alert_subject'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Subject'),
      '#config_target' => self::CONFIG . ':alert_subject',
    ];
    $form['alert']['alert_body'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Body'),
      '#description' => $this->t('Do not add personal data: the alert is sent to the site owner. @placeholders', ['@placeholders' => $placeholders]),
      '#rows' => 8,
      '#config_target' => self::CONFIG . ':alert_body',
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $prefix = $form_state->getValue('reference_prefix');
    if (!is_string($prefix) || preg_match(ReferenceGenerator::PREFIX_PATTERN, $prefix) !== 1) {
      $form_state->setErrorByName('reference_prefix', $this->t('The prefix must contain one to eight uppercase letters or digits.'));
    }

    $retention = $form_state->getValue('retention_days');
    if (!is_numeric($retention) || (int) $retention < 0 || (string) (int) $retention !== (string) $retention) {
      $form_state->setErrorByName('retention_days', $this->t('The retention period must be a whole number of days, 0 or more.'));
    }

    foreach ($this->splitRecipients($form_state->getValue('alert_recipients')) as $recipient) {
      if (!$this->emailValidator->isValid($recipient)) {
        $form_state->setErrorByName('alert_recipients', $this->t('%recipient is not a valid email address.', ['%recipient' => $recipient]));
      }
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
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $contact = $form_state->getValue('contact_details');
    $this->state->set(HandoffHooks::STATE_CONTACT, is_string($contact) ? trim($contact) : '');
    $this->state->set(AlertSender::STATE_RECIPIENTS, implode(', ', $this->splitRecipients($form_state->getValue('alert_recipients'))));
    parent::submitForm($form, $form_state);
  }

  /**
   * Returns a string value from State.
   */
  private function stateString(string $key): string {
    $value = $this->state->get($key, '');
    return is_string($value) ? $value : '';
  }

  /**
   * Splits a list of recipients separated by commas.
   *
   * @return list<string>
   *   The recipients, without empty entries.
   */
  private function splitRecipients(mixed $value): array {
    if (!is_string($value)) {
      return [];
    }
    return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $recipient): bool => $recipient !== ''));
  }

}
