<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\webform_handoff\Entity\Handoff;
use Drupal\webform_handoff\Hook\HandoffHooks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the failure screen shown in the inline confirmation.
 */
#[Group('webform_handoff')]
#[RunTestsInSeparateProcesses]
final class FailureScreenTest extends KernelTestBase {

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
   * Tests the failure screen when the recipient email failed.
   */
  public function testFailureScreen(): void {
    $this->createWebform('fail@example.com');
    $submission = $this->submit();
    $reference = $this->getReference($submission);

    // The generic error message of core is not displayed.
    self::assertSame([], \Drupal::messenger()->messagesByType('error'));

    $variables = $this->preprocess($submission);
    self::assertIsArray($variables['message']);
    self::assertSame('webform_handoff_failure', $variables['message']['#theme'] ?? NULL);
    self::assertSame($reference, $variables['message']['#reference'] ?? NULL);

    $markup = (string) \Drupal::service('renderer')->renderInIsolation($variables['message']);
    self::assertStringContainsString('Your request could not be transmitted', $markup);
    self::assertStringContainsString($reference, $markup);
    self::assertStringContainsString('Phone 000 000 00 00', $markup);
    self::assertStringContainsString('Date of the attempt:', $markup);
    self::assertStringContainsString('>Print<', $markup);
    self::assertStringContainsString('Save as PDF', $markup);
    self::assertStringContainsString('download="' . $reference . '.pdf"', $markup);
    self::assertStringContainsString('href="data:application/pdf;base64,', $markup);
    self::assertStringNotContainsString('Thank you', $markup);

    // The PDF receipt contains the reference.
    $encoded = $variables['message']['#pdf'] ?? NULL;
    self::assertIsString($encoded);
    $pdf = base64_decode($encoded, TRUE);
    self::assertIsString($pdf);
    self::assertStringStartsWith('%PDF-1.4', $pdf);
    self::assertStringContainsString('(' . $reference . ')', $pdf);

    self::assertTrue($this->noticeShown($reference));
  }

  /**
   * Tests that the confirmation is unchanged when the recipient email is sent.
   */
  public function testNoFailureScreenOnSuccess(): void {
    $this->createWebform('pharmacy@example.com');
    $submission = $this->submit();

    $variables = $this->preprocess($submission);
    self::assertSame(['#markup' => 'Thank you'], $variables['message']);
    self::assertFalse($this->noticeShown($this->getReference($submission)));
  }

  /**
   * Tests that a submission not processed in this request is ignored.
   */
  public function testUnprocessedSubmission(): void {
    $this->createWebform('fail@example.com');
    $submission = WebformSubmission::create(['webform_id' => 'handoff_screen_test']);

    $variables = $this->preprocess($submission);
    self::assertSame(['#markup' => 'Thank you'], $variables['message']);
  }

  /**
   * Creates the test webform.
   */
  private function createWebform(string $recipient): void {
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
    $webform = Webform::create([
      'id' => 'handoff_screen_test',
      'title' => 'Handoff screen test',
      'elements' => "name:\n  '#type': textfield\n  '#title': Name\n",
      'handlers' => [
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
            'acknowledgement_handler' => 'acknowledgement',
            'failure_display' => 'inline',
          ],
        ],
      ],
    ]);
    $webform->setSetting('results_disabled', TRUE);
    $webform->setSetting('confirmation_type', WebformInterface::CONFIRMATION_INLINE);
    $webform->save();
  }

  /**
   * Submits the webform and runs the end of processing.
   */
  private function submit(): WebformSubmissionInterface {
    $submission = WebformSubmission::create([
      'webform_id' => 'handoff_screen_test',
      'data' => ['name' => 'Jane Doe'],
    ]);
    $submission->save();
    \Drupal::service('webform_handoff.finalizer')->finalize($submission);
    return $submission;
  }

  /**
   * Returns the reference of a submission.
   */
  private function getReference(WebformSubmissionInterface $submission): string {
    $reference = \Drupal::service('webform_handoff.context')->getReference($submission);
    self::assertIsString($reference);
    return $reference;
  }

  /**
   * Runs the confirmation preprocessing of the handoff handler.
   *
   * @return array<mixed>
   *   The variables of the confirmation template.
   */
  private function preprocess(WebformSubmissionInterface $submission): array {
    $variables = [
      'webform_submission' => $submission,
      'message' => ['#markup' => 'Thank you'],
    ];
    $submission->getWebform()->getHandler('handoff')->preprocessConfirmation($variables);
    return $variables;
  }

  /**
   * Tells whether the failure screen was recorded as shown.
   */
  private function noticeShown(string $reference): bool {
    \Drupal::entityTypeManager()->getStorage('webform_handoff')->resetCache();
    $records = \Drupal::entityTypeManager()->getStorage('webform_handoff')->loadByProperties(['reference' => $reference]);
    $record = reset($records);
    self::assertInstanceOf(Handoff::class, $record);
    return in_array($record->get('visitor_notice_shown')->value, [TRUE, 1, '1'], TRUE);
  }

}
