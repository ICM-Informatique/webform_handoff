<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;
use Drupal\webform\WebformInterface;
use Drupal\webform_handoff\Entity\Handoff;
use Drupal\webform_handoff\SubmissionState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the deletion of uploaded files and the delivery record.
 */
#[Group('webform_handoff')]
#[RunTestsInSeparateProcesses]
final class RecordAndFilesTest extends KernelTestBase {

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
  }

  /**
   * Tests a successful handoff with an uploaded file.
   */
  public function testSuccessfulHandoff(): void {
    $this->createWebform('pharmacy@example.com');
    [$fid, $uri] = $this->createUploadedFile();
    $reference = $this->submitAndFinish($fid);

    self::assertNull(File::load($fid));
    self::assertFileDoesNotExist($uri);

    $record = $this->loadRecord($reference);
    self::assertSame('handoff_files_test', $record->get('webform')->value);
    self::assertSame(SubmissionState::STATUS_SENT, $record->get('recipient_status')->value);
    self::assertSame(SubmissionState::STATUS_SENT, $record->get('acknowledgement_status')->value);
    self::assertSame(Handoff::ALERT_NOT_APPLICABLE, $record->get('alert_status')->value);
    self::assertSame([['mime_type' => 'application/pdf', 'size' => 18, 'deleted' => TRUE]], $record->getFileOutcomes());
    $this->assertNoPersonalData($record);
  }

  /**
   * Tests that the files are deleted when the recipient email fails.
   */
  public function testFailedHandoff(): void {
    $this->createWebform('fail@example.com');
    [$fid, $uri] = $this->createUploadedFile();
    $reference = $this->submitAndFinish($fid);

    self::assertNull(File::load($fid));
    self::assertFileDoesNotExist($uri);

    $record = $this->loadRecord($reference);
    self::assertSame(SubmissionState::STATUS_FAILED, $record->get('recipient_status')->value);
    self::assertSame(SubmissionState::STATUS_CANCELLED, $record->get('acknowledgement_status')->value);
    $this->assertNoPersonalData($record);
  }

  /**
   * Tests the purge of the records older than the retention period.
   */
  public function testPurge(): void {
    $storage = \Drupal::entityTypeManager()->getStorage('webform_handoff');
    $now = \Drupal::time()->getRequestTime();
    foreach (['WH-OLD2-OLD2' => $now - 400 * 86400, 'WH-NEW2-NEW2' => $now - 10 * 86400] as $reference => $created) {
      $storage->create([
        'reference' => $reference,
        'webform' => 'handoff_files_test',
        'created' => $created,
        'recipient_status' => SubmissionState::STATUS_SENT,
        'acknowledgement_status' => SubmissionState::STATUS_SENT,
      ])->save();
    }

    $this->config('webform_handoff.settings')->set('retention_days', 0)->save();
    self::assertSame(0, \Drupal::service('webform_handoff.purger')->purgeExpired());

    $this->config('webform_handoff.settings')->set('retention_days', 365)->save();
    \Drupal::service('cron')->run();
    $references = array_map(
      static fn ($record): string => $record instanceof Handoff ? $record->getReference() : '',
      array_values($storage->loadMultiple()),
    );
    self::assertSame(['WH-NEW2-NEW2'], $references);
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
      'id' => 'handoff_files_test',
      'title' => 'Handoff files test',
      'elements' => "name:\n  '#type': textfield\n  '#title': Name\nprescription:\n  '#type': managed_file\n  '#title': Prescription\n  '#uri_scheme': public\n",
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
   * Creates a temporary file, as uploaded by a visitor.
   *
   * @return array{int, string}
   *   The file ID and URI.
   */
  private function createUploadedFile(): array {
    $uri = 'public://prescription-jane-doe.pdf';
    file_put_contents($uri, '%PDF-1.4 test file');
    $file = File::create([
      'uri' => $uri,
      'filename' => 'prescription-jane-doe.pdf',
      'filemime' => 'application/pdf',
      'status' => 0,
    ]);
    $file->save();
    return [(int) $file->id(), $uri];
  }

  /**
   * Submits the webform, runs the end of processing and returns the reference.
   */
  private function submitAndFinish(int $fid): string {
    $submission = WebformSubmission::create([
      'webform_id' => 'handoff_files_test',
      'data' => ['name' => 'Jane Doe', 'prescription' => $fid],
    ]);
    $submission->save();
    $reference = \Drupal::service('webform_handoff.context')->getReference($submission);
    self::assertIsString($reference);
    \Drupal::service('webform_handoff.finalizer')->destruct();
    return $reference;
  }

  /**
   * Loads the record of a reference.
   */
  private function loadRecord(string $reference): Handoff {
    $records = \Drupal::entityTypeManager()->getStorage('webform_handoff')->loadByProperties(['reference' => $reference]);
    self::assertCount(1, $records);
    $record = reset($records);
    self::assertInstanceOf(Handoff::class, $record);
    return $record;
  }

  /**
   * Asserts that a record contains no personal data.
   */
  private function assertNoPersonalData(Handoff $record): void {
    $values = json_encode($record->toArray(), JSON_THROW_ON_ERROR);
    foreach (['Jane', 'Doe', 'prescription-jane', 'example.com'] as $personal) {
      self::assertStringNotContainsString($personal, $values);
    }
  }

}
