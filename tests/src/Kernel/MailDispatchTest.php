<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\webform_handoff\SubmissionState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the interception and dispatch of the emails of tracked submissions.
 */
#[Group('webform_handoff')]
#[RunTestsInSeparateProcesses]
final class MailDispatchTest extends KernelTestBase {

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
    // KernelTestBase forces the core test mail collector through a
    // configuration override: replace it by the failing collector.
    $overrides = $GLOBALS['config'] ?? [];
    $GLOBALS['config'] = array_replace_recursive(is_array($overrides) ? $overrides : [], [
      'system.mail' => ['interface' => ['default' => 'webform_handoff_failing_collector']],
    ]);
    \Drupal::configFactory()->reset('system.mail');
    \Drupal::state()->set('system.test_mail_collector', []);
  }

  /**
   * Tests that both emails are sent once, in order, with the reference.
   */
  public function testRecipientAndAcknowledgementSent(): void {
    $this->createWebform('pharmacy@example.com', TRUE);
    $submission = $this->submit();

    // The designated emails are held; the copy handler is not designated and
    // Webform sends it normally.
    self::assertSame(['copy@example.com'], array_column($this->getMails(), 'to'));

    $this->endRequest();
    $mails = $this->getMails();
    self::assertCount(3, $mails);
    self::assertSame('copy@example.com', $mails[0]['to']);
    self::assertSame('pharmacy@example.com', $mails[1]['to']);
    self::assertSame('visitor@example.com', $mails[2]['to']);

    $state = $this->getState($submission);
    self::assertStringContainsString($state->reference, $this->getBody($mails[1]));
    self::assertStringContainsString($state->reference, $this->getBody($mails[2]));
    self::assertSame(SubmissionState::STATUS_SENT, $state->statuses[SubmissionState::ROLE_RECIPIENT] ?? NULL);
    self::assertSame(SubmissionState::STATUS_SENT, $state->statuses[SubmissionState::ROLE_ACKNOWLEDGEMENT] ?? NULL);
    self::assertTrue($state->finished);
    self::assertSame([], $state->held);
  }

  /**
   * Tests that the acknowledgement is not sent when the recipient fails.
   */
  public function testRecipientFailure(): void {
    $this->createWebform('fail@example.com', TRUE);
    $submission = $this->submit();
    $this->endRequest();

    // The acknowledgement is replaced by the failure email to the visitor.
    $mails = $this->getMails();
    self::assertSame(['copy@example.com', 'visitor@example.com'], array_column($mails, 'to'));
    self::assertSame('webform_handoff_visitor_failure', $mails[1]['id'] ?? NULL);

    $state = $this->getState($submission);
    self::assertSame(SubmissionState::STATUS_FAILED, $state->statuses[SubmissionState::ROLE_RECIPIENT] ?? NULL);
    self::assertSame(SubmissionState::STATUS_CANCELLED, $state->statuses[SubmissionState::ROLE_ACKNOWLEDGEMENT] ?? NULL);
  }

  /**
   * Tests a webform without acknowledgement handler.
   */
  public function testWithoutAcknowledgement(): void {
    $this->createWebform('pharmacy@example.com', FALSE);
    $submission = $this->submit();
    $this->endRequest();

    // The acknowledgement handler is not designated: Webform sends it during
    // postSave, before the held recipient email is dispatched.
    $recipients = array_column($this->getMails(), 'to');
    self::assertSame(['copy@example.com', 'visitor@example.com', 'pharmacy@example.com'], $recipients);

    $state = $this->getState($submission);
    self::assertSame(SubmissionState::STATUS_SENT, $state->statuses[SubmissionState::ROLE_RECIPIENT] ?? NULL);
    self::assertSame(SubmissionState::STATUS_NOT_CONFIGURED, $state->statuses[SubmissionState::ROLE_ACKNOWLEDGEMENT] ?? NULL);
  }

  /**
   * Tests that emails of other modules are not held.
   */
  public function testOtherEmailsNotHeld(): void {
    $this->createWebform('pharmacy@example.com', TRUE);
    \Drupal::service('plugin.manager.mail')->mail('webform_handoff_test', 'other', 'other@example.com', 'en');
    self::assertSame(['other@example.com'], array_column($this->getMails(), 'to'));
  }

  /**
   * Tests that the outcome does not depend on the weight of the handler.
   */
  public function testHandlerBeforeEmailHandlers(): void {
    $this->createWebform('pharmacy@example.com', TRUE, -10);
    $submission = $this->submit();
    self::assertSame(['copy@example.com'], array_column($this->getMails(), 'to'));

    $this->endRequest();
    self::assertSame(['copy@example.com', 'pharmacy@example.com', 'visitor@example.com'], array_column($this->getMails(), 'to'));
    $state = $this->getState($submission);
    self::assertSame(SubmissionState::STATUS_SENT, $state->statuses[SubmissionState::ROLE_RECIPIENT] ?? NULL);
  }

  /**
   * Tests that the end of processing runs only once.
   */
  public function testFinalizeRunsOnce(): void {
    $this->createWebform('pharmacy@example.com', TRUE);
    $submission = $this->submit();
    $finalizer = \Drupal::service('webform_handoff.finalizer');
    $finalizer->finalize($submission);
    $finalizer->finalize($submission);
    $finalizer->destruct();
    self::assertSame(['copy@example.com', 'pharmacy@example.com', 'visitor@example.com'], array_column($this->getMails(), 'to'));
  }

  /**
   * Simulates the end of the request.
   */
  private function endRequest(): void {
    \Drupal::service('webform_handoff.finalizer')->destruct();
  }

  /**
   * Creates the test webform.
   *
   * @param string $recipient
   *   The address of the recipient email.
   * @param bool $with_acknowledgement
   *   Whether the handoff handler designates the acknowledgement handler.
   * @param int $handoff_weight
   *   The weight of the handoff handler.
   *
   * @return \Drupal\webform\WebformInterface
   *   The webform.
   */
  private function createWebform(string $recipient, bool $with_acknowledgement, int $handoff_weight = 3): WebformInterface {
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
        'body' => 'Reference: [webform_submission:handoff-reference]',
        'html' => FALSE,
      ],
    ];
    $webform = Webform::create([
      'id' => 'handoff_mail_test',
      'title' => 'Handoff mail test',
      'elements' => "name:\n  '#type': textfield\n  '#title': Name\n",
      'handlers' => [
        'copy' => $email('copy', 'copy@example.com', 0),
        'recipient' => $email('recipient', $recipient, 1),
        'acknowledgement' => $email('acknowledgement', 'visitor@example.com', 2),
        'handoff' => [
          'id' => 'handoff',
          'handler_id' => 'handoff',
          'label' => 'Handoff',
          'notes' => '',
          'status' => TRUE,
          'conditions' => [],
          'weight' => $handoff_weight,
          'settings' => [
            'recipient_handler' => 'recipient',
            'acknowledgement_handler' => $with_acknowledgement ? 'acknowledgement' : '',
            'failure_display' => 'inline',
          ],
        ],
      ],
    ]);
    $webform->setSetting('results_disabled', TRUE);
    $webform->setSetting('confirmation_type', WebformInterface::CONFIRMATION_INLINE);
    $webform->save();
    return $webform;
  }

  /**
   * Submits the test webform.
   */
  private function submit(): WebformSubmissionInterface {
    $submission = WebformSubmission::create([
      'webform_id' => 'handoff_mail_test',
      'data' => ['name' => 'Test visitor'],
    ]);
    $submission->save();
    return $submission;
  }

  /**
   * Returns the state of a tracked submission.
   */
  private function getState(WebformSubmissionInterface $submission): SubmissionState {
    $state = \Drupal::service('webform_handoff.context')->getState($submission);
    self::assertNotNull($state);
    return $state;
  }

  /**
   * Returns the collected emails.
   *
   * @return list<array<mixed>>
   *   The collected emails.
   *
   * @phpstan-impure
   */
  private function getMails(): array {
    $mails = \Drupal::state()->get('system.test_mail_collector', []);
    self::assertIsArray($mails);
    return array_values(array_filter($mails, 'is_array'));
  }

  /**
   * Returns the body of a collected email as a string.
   *
   * @param array<mixed> $mail
   *   The collected email.
   */
  private function getBody(array $mail): string {
    $body = $mail['body'] ?? '';
    return is_scalar($body) || $body instanceof \Stringable ? (string) $body : '';
  }

}
