<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;
use Drupal\webform\WebformInterface;
use Drupal\webform_handoff\AlertSender;
use Drupal\webform_handoff\Entity\Handoff;
use Drupal\webform_handoff\Hook\HandoffHooks;
use Drupal\webform_handoff\SubmissionState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the failure email to the visitor and the alert to the site owner.
 */
#[Group('webform_handoff')]
#[RunTestsInSeparateProcesses]
final class FailureNotificationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    $this->installEntitySchema('user');
    $this->container->get('module_installer')->install(['webform_handoff', 'webform_handoff_test']);
    $this->config('system.site')->set('mail', 'site@example.com')->save();
    $overrides = $GLOBALS['config'] ?? [];
    $GLOBALS['config'] = array_replace_recursive(is_array($overrides) ? $overrides : [], [
      'system.mail' => ['interface' => ['default' => 'webform_handoff_failing_collector']],
    ]);
    \Drupal::configFactory()->reset('system.mail');
    \Drupal::state()->set('system.test_mail_collector', []);
    \Drupal::state()->set(HandoffHooks::STATE_CONTACT, 'Phone 000 000 00 00');
  }

  /**
   * Tests a failed handoff: the visitor and the site owner are informed.
   */
  public function testFailureNotifiesVisitorAndOwner(): void {
    \Drupal::state()->set(AlertSender::STATE_RECIPIENTS, 'owner@example.com');
    $this->createWebform('fail@example.com', TRUE);
    $reference = $this->submit();

    $visitor = $this->getMails('webform_handoff_visitor_failure');
    self::assertCount(1, $visitor);
    self::assertSame('visitor@example.com', $visitor[0]['to']);
    self::assertStringContainsString($reference, $this->text($visitor[0], 'subject'));
    self::assertStringContainsString($reference, $this->text($visitor[0], 'body'));
    self::assertStringContainsString('Phone 000 000 00 00', $this->text($visitor[0], 'body'));
    self::assertSame([], $this->getMails('webform_handoff_test_acknowledgement'));

    $alert = $this->getMails('webform_handoff_alert');
    self::assertCount(1, $alert);
    self::assertSame('owner@example.com', $alert[0]['to']);
    self::assertStringContainsString($reference, $this->text($alert[0], 'subject'));
    self::assertStringContainsString('handoff_test', $this->text($alert[0], 'body'));
    // The email failed in the mail system: it could not be delivered.
    self::assertStringContainsString('could not be delivered.', $this->text($alert[0], 'body'));
    foreach (['Jane', 'visitor@', 'fail@'] as $personal) {
      self::assertStringNotContainsString($personal, $this->text($alert[0], 'subject') . $this->text($alert[0], 'body'));
    }

    $record = $this->loadRecord($reference);
    self::assertSame(SubmissionState::STATUS_FAILED, $record->get('recipient_status')->value);
    self::assertSame(SubmissionState::STATUS_CANCELLED, $record->get('acknowledgement_status')->value);
    self::assertSame('Failed', $record->getOptionLabel('recipient_status'));
    self::assertSame('Cancelled', $record->getOptionLabel('acknowledgement_status'));
    self::assertSame(SubmissionState::STATUS_SENT, $record->get('visitor_failure_email')->value);
    self::assertSame(Handoff::ALERT_SENT, $record->get('alert_status')->value);
    self::assertSame(1, $this->attempts($record));
    self::assertNotNull($record->get('alert_sent')->value);
  }

  /**
   * Tests that a pending alert is retried by cron until it is sent.
   */
  public function testAlertRetriedByCron(): void {
    $this->createWebform('fail@example.com', TRUE);
    $reference = $this->submit();

    // No alert recipient is configured: the alert stays pending.
    $record = $this->loadRecord($reference);
    self::assertSame(Handoff::ALERT_PENDING, $record->get('alert_status')->value);
    self::assertSame(1, $this->attempts($record));
    self::assertNull($record->get('alert_sent')->value);

    // The alert email fails: it stays pending.
    \Drupal::state()->set(AlertSender::STATE_RECIPIENTS, 'fail@example.com');
    \Drupal::service('cron')->run();
    $record = $this->loadRecord($reference);
    self::assertSame(Handoff::ALERT_PENDING, $record->get('alert_status')->value);
    self::assertSame(2, $this->attempts($record));

    // The alert email is sent.
    \Drupal::state()->set(AlertSender::STATE_RECIPIENTS, 'owner@example.com');
    \Drupal::service('cron')->run();
    $record = $this->loadRecord($reference);
    self::assertSame(Handoff::ALERT_SENT, $record->get('alert_status')->value);
    self::assertSame(3, $this->attempts($record));
    self::assertNotNull($record->get('alert_sent')->value);
    self::assertCount(1, $this->getMails('webform_handoff_alert'));

    // A sent alert is not sent again.
    \Drupal::service('cron')->run();
    self::assertCount(1, $this->getMails('webform_handoff_alert'));
  }

  /**
   * Tests a failed handoff without acknowledgement handler.
   */
  public function testFailureWithoutAcknowledgement(): void {
    \Drupal::state()->set(AlertSender::STATE_RECIPIENTS, 'owner@example.com');
    $this->createWebform('fail@example.com', FALSE);
    $reference = $this->submit();

    self::assertSame([], $this->getMails('webform_handoff_visitor_failure'));
    $record = $this->loadRecord($reference);
    self::assertSame('not_applicable', $record->get('visitor_failure_email')->value);
    self::assertSame(Handoff::ALERT_SENT, $record->get('alert_status')->value);
  }

  /**
   * Tests that a successful handoff sends neither failure email nor alert.
   */
  public function testSuccessSendsNoNotification(): void {
    \Drupal::state()->set(AlertSender::STATE_RECIPIENTS, 'owner@example.com');
    $this->createWebform('pharmacy@example.com', TRUE);
    $reference = $this->submit();

    self::assertSame([], $this->getMails('webform_handoff_visitor_failure'));
    self::assertSame([], $this->getMails('webform_handoff_alert'));
    self::assertCount(1, $this->getMails('webform_handoff_test_acknowledgement'));
    $record = $this->loadRecord($reference);
    self::assertSame('not_applicable', $record->get('visitor_failure_email')->value);
    self::assertSame(Handoff::ALERT_NOT_APPLICABLE, $record->get('alert_status')->value);
    self::assertSame(0, $this->attempts($record));
  }

  /**
   * Creates the test webform.
   */
  private function createWebform(string $recipient, bool $with_acknowledgement): void {
    $email = static fn (string $id, string $to, int $weight): array => [
      'id' => 'email',
      'handler_id' => $id,
      'label' => $id,
      'notes' => '',
      'status' => TRUE,
      'conditions' => [],
      'weight' => $weight,
      'settings' => [
        'to_mail' => $to,
        'from_mail' => 'site@example.com',
        'subject' => 'Submission [webform_submission:handoff-reference]',
        'body' => 'Name: [webform_submission:values:name]',
        'html' => FALSE,
      ],
    ];
    $handlers = [
      'recipient' => $email('recipient', $recipient, 0),
      'acknowledgement' => $email('acknowledgement', 'visitor@example.com', 1),
      'handoff' => [
        'id' => 'handoff',
        'handler_id' => 'handoff',
        'label' => 'Handoff',
        'notes' => '',
        'status' => TRUE,
        'conditions' => [],
        'weight' => 2,
        'settings' => [
          'recipient_handler' => 'recipient',
          'acknowledgement_handler' => $with_acknowledgement ? 'acknowledgement' : '',
          'failure_display' => 'inline',
        ],
      ],
    ];
    if (!$with_acknowledgement) {
      unset($handlers['acknowledgement']);
    }
    $webform = Webform::create([
      'id' => 'handoff_test',
      'title' => 'Handoff test',
      'elements' => "name:\n  '#type': textfield\n  '#title': Name\n",
      'handlers' => $handlers,
    ]);
    $webform->setSetting('results_disabled', TRUE);
    $webform->setSetting('confirmation_type', WebformInterface::CONFIRMATION_INLINE);
    $webform->save();
  }

  /**
   * Submits the webform, runs the end of processing and returns the reference.
   */
  private function submit(): string {
    $submission = WebformSubmission::create([
      'webform_id' => 'handoff_test',
      'data' => ['name' => 'Jane Doe'],
    ]);
    $submission->save();
    $reference = \Drupal::service('webform_handoff.context')->getReference($submission);
    self::assertIsString($reference);
    \Drupal::service('webform_handoff.finalizer')->destruct();
    return $reference;
  }

  /**
   * Returns the collected emails with a given ID.
   *
   * @phpstan-impure
   *
   * @return list<array<mixed>>
   *   The emails.
   */
  private function getMails(string $id): array {
    $mails = \Drupal::state()->get('system.test_mail_collector', []);
    $result = [];
    foreach (is_array($mails) ? $mails : [] as $mail) {
      if (is_array($mail) && ($mail['id'] ?? NULL) === $id) {
        $result[] = $mail;
      }
    }
    return $result;
  }

  /**
   * Returns a text part of an email.
   *
   * @param array<mixed> $mail
   *   The email.
   * @param string $part
   *   The part: subject or body.
   */
  private function text(array $mail, string $part): string {
    $value = $mail[$part] ?? '';
    return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
  }

  /**
   * Returns the number of alert attempts of a record.
   */
  private function attempts(Handoff $record): int {
    $value = $record->get('alert_attempts')->value;
    return is_numeric($value) ? (int) $value : -1;
  }

  /**
   * Loads the record of a reference.
   */
  private function loadRecord(string $reference): Handoff {
    \Drupal::entityTypeManager()->getStorage('webform_handoff')->resetCache();
    $records = \Drupal::entityTypeManager()->getStorage('webform_handoff')->loadByProperties(['reference' => $reference]);
    self::assertCount(1, $records);
    $record = reset($records);
    self::assertInstanceOf(Handoff::class, $record);
    return $record;
  }

}
