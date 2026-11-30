<?php

declare(strict_types=1);

namespace Drupal\webform_handoff_test\Plugin\Mail;

use Drupal\Core\Mail\Attribute\Mail;
use Drupal\Core\Mail\Plugin\Mail\TestMailCollector;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Collects emails like the core test collector, but fails for one address.
 *
 * Emails sent to fail@example.com are reported as failed and not collected.
 */
#[Mail(
  id: 'webform_handoff_failing_collector',
  label: new TranslatableMarkup('Webform Handoff failing mail collector'),
  description: new TranslatableMarkup('Collects emails and reports a failure for fail@example.com.'),
)]
final class FailingMailCollector extends TestMailCollector {

  /**
   * The address for which sending fails.
   */
  public const FAILING_ADDRESS = 'fail@example.com';

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $message
   *   The message.
   */
  public function mail(array $message): bool {
    $to = $message['to'] ?? '';
    if (is_string($to) && str_contains($to, self::FAILING_ADDRESS)) {
      return FALSE;
    }
    return parent::mail($message);
  }

}
