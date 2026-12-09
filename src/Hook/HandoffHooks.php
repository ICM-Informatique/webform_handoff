<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\webform_handoff\AlertSender;
use Drupal\webform_handoff\HandoffContext;
use Drupal\webform_handoff\HandoffMailer;
use Drupal\webform_handoff\HandoffPurger;
use Drupal\webform_handoff\HeldMessage;

/**
 * Hook implementations for Webform Handoff.
 */
final class HandoffHooks {

  use StringTranslationTrait;

  /**
   * Constructs a HandoffHooks object.
   *
   * @param \Drupal\webform_handoff\HandoffContext $context
   *   The handoff context.
   * @param \Drupal\webform_handoff\HandoffPurger $purger
   *   The purger.
   * @param \Drupal\webform_handoff\AlertSender $alertSender
   *   The alert sender.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state.
   */
  public function __construct(
    private readonly HandoffContext $context,
    private readonly HandoffPurger $purger,
    private readonly AlertSender $alertSender,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly StateInterface $state,
  ) {}

  /**
   * The state key of the contact details shown to the visitor on failure.
   */
  public const STATE_CONTACT = 'webform_handoff.contact_details';

  /**
   * Implements hook_theme().
   *
   * @return array<string, array<string, mixed>>
   *   The theme hooks.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'webform_handoff_failure' => [
        'variables' => [
          'title' => NULL,
          'reference' => NULL,
          'date' => NULL,
          'message' => NULL,
          'contact' => NULL,
          'pdf' => NULL,
          'pdf_file_name' => NULL,
        ],
      ],
    ];
  }

  /**
   * Implements hook_cron().
   *
   * Retries the pending alerts and deletes the handoff records older than
   * the retention period.
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->alertSender->retryPending();
    $this->purger->purgeExpired();
  }

  /**
   * Implements hook_mail().
   *
   * Builds the failure email to the visitor and the alert to the site owner
   * from the texts of the module settings. Placeholders in square brackets
   * are replaced; the emails contain no personal data.
   *
   * @param string $key
   *   The email key.
   * @param array<mixed> $message
   *   The message.
   * @param array<mixed> $params
   *   The parameters.
   */
  #[Hook('mail')]
  public function mail(string $key, array &$message, array $params): void {
    $config = $this->configFactory->get('webform_handoff.settings');
    // The word that completes "could not be" in the alert, in the language of
    // the email.
    $options = [
      'langcode' => is_string($message['langcode'] ?? NULL) ? $message['langcode'] : NULL,
      'context' => 'Webform Handoff alert',
    ];
    $nature = $this->stringParam($params, 'nature') === 'not_sent'
      ? $this->t('sent', [], $options)
      : $this->t('delivered', [], $options);
    $replacements = [
      '[reference]' => $this->stringParam($params, 'reference'),
      '[webform]' => $this->stringParam($params, 'webform'),
      '[date]' => $this->stringParam($params, 'date'),
      '[nature]' => (string) $nature,
      '[contact]' => $this->getContactDetails(),
    ];
    $prefix = match ($key) {
      'visitor_failure' => 'visitor_failure',
      'alert' => 'alert',
      default => NULL,
    };
    if ($prefix === NULL) {
      return;
    }
    $subject = $config->get($prefix . '_subject');
    $body = $config->get($prefix . '_body');
    $message['subject'] = strtr(is_string($subject) ? $subject : '', $replacements);
    $parts = is_array($message['body'] ?? NULL) ? $message['body'] : [];
    $parts[] = strtr(is_string($body) ? $body : '', $replacements);
    $message['body'] = $parts;
  }

  /**
   * Implements hook_mail_alter().
   *
   * Cancels the first send of the emails of the designated email handlers of
   * a tracked submission and holds them; they are dispatched again at the end
   * of processing, which gives the real result of the send.
   *
   * @param array<mixed> $message
   *   The message.
   */
  #[Hook('mail_alter')]
  public function mailAlter(array &$message): void {
    if (HandoffMailer::isDispatched($message)) {
      return;
    }
    $held = HeldMessage::fromMessage($message);
    if ($held !== NULL && $this->context->hold($held)) {
      $message['send'] = FALSE;
    }
  }

  /**
   * Returns a string parameter of an email.
   *
   * @param array<mixed> $params
   *   The parameters.
   * @param string $name
   *   The parameter name.
   */
  private function stringParam(array $params, string $name): string {
    $value = $params[$name] ?? '';
    return is_string($value) ? $value : '';
  }

  /**
   * Returns the contact details shown to the visitor on failure.
   */
  private function getContactDetails(): string {
    $value = $this->state->get(self::STATE_CONTACT, '');
    return is_string($value) ? $value : '';
  }

  /**
   * Implements hook_token_info().
   *
   * @return array<string, array<string, array<string, array<string, mixed>>>>
   *   The token information.
   */
  #[Hook('token_info')]
  public function tokenInfo(): array {
    return [
      'tokens' => [
        'webform_submission' => [
          'handoff-reference' => [
            'name' => $this->t('Handoff reference'),
            'description' => $this->t('The reference given to the submission by the Webform Handoff handler, for example WH-7KQ4-M2XP.'),
          ],
        ],
      ],
    ];
  }

  /**
   * Implements hook_tokens().
   *
   * @param string $type
   *   The token type.
   * @param array<string, string> $tokens
   *   The tokens to replace, keyed by name.
   * @param array<string, mixed> $data
   *   The token data.
   * @param array<string, mixed> $options
   *   The token options.
   * @param \Drupal\Core\Render\BubbleableMetadata $bubbleable_metadata
   *   The bubbleable metadata.
   *
   * @return array<string, string>
   *   The replacements, keyed by original token.
   */
  #[Hook('tokens')]
  public function tokens(string $type, array $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata): array {
    if ($type !== 'webform_submission' || !isset($tokens['handoff-reference'])) {
      return [];
    }
    $submission = $data['webform_submission'] ?? NULL;
    if (!$submission instanceof WebformSubmissionInterface) {
      return [];
    }
    $reference = $this->context->getReference($submission);
    if ($reference === NULL) {
      return [];
    }
    // The reference belongs to one submission: never cache it.
    $bubbleable_metadata->setCacheMaxAge(0);
    return [$tokens['handoff-reference'] => $reference];
  }

}
