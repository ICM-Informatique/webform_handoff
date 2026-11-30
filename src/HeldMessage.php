<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

/**
 * An email prepared by Webform whose first send was cancelled.
 *
 * It holds the arguments of the original call to the mail manager, so that
 * the email can be dispatched again unchanged. It contains personal data
 * (addresses, body, attachments): it lives in memory for the current request
 * only and is never stored or logged.
 */
final class HeldMessage {

  /**
   * Constructs a HeldMessage.
   *
   * @param string $module
   *   The module that sends the email.
   * @param string $key
   *   The email key.
   * @param string $to
   *   The recipient addresses.
   * @param string $langcode
   *   The language code.
   * @param array<mixed> $params
   *   The email parameters.
   * @param string|null $reply
   *   The reply-to address, if any.
   */
  public function __construct(
    public readonly string $module,
    public readonly string $key,
    public readonly string $to,
    public readonly string $langcode,
    public readonly array $params,
    public readonly ?string $reply,
  ) {}

  /**
   * Creates a held message from a message passed to hook_mail_alter().
   *
   * @param array<mixed> $message
   *   The message.
   *
   * @return self|null
   *   The held message, or NULL when the message is not complete.
   */
  public static function fromMessage(array $message): ?self {
    $module = $message['module'] ?? NULL;
    $key = $message['key'] ?? NULL;
    $to = $message['to'] ?? NULL;
    $langcode = $message['langcode'] ?? NULL;
    $params = $message['params'] ?? [];
    $reply = $message['reply-to'] ?? NULL;
    if (!is_string($module) || !is_string($key) || !is_string($to) || !is_string($langcode) || !is_array($params)) {
      return NULL;
    }
    return new self($module, $key, $to, $langcode, $params, is_string($reply) ? $reply : NULL);
  }

}
