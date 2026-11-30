<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\webform\WebformSubmissionInterface;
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
   */
  public function __construct(
    private readonly HandoffContext $context,
    private readonly HandoffPurger $purger,
  ) {}

  /**
   * Implements hook_cron().
   *
   * Deletes the handoff records older than the retention period.
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->purger->purgeExpired();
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
