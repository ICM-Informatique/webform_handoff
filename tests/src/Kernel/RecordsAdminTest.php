<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\webform_handoff\Controller\HandoffRecordController;
use Drupal\webform_handoff\Entity\Handoff;
use Drupal\webform_handoff\SubmissionState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the list and the detail of the handoff records.
 */
#[Group('webform_handoff')]
#[RunTestsInSeparateProcesses]
final class RecordsAdminTest extends KernelTestBase {

  use UserCreationTrait;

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
    $this->container->get('module_installer')->install(['webform_handoff']);
    \Drupal::service('router.builder')->rebuild();
    // The first user is the administrator: create it so that the other users
    // have only their permissions.
    $this->createUser();
  }

  /**
   * Tests the access to the list and to the detail.
   */
  public function testAccess(): void {
    $record = $this->createRecord('WH-AAAA-AAAA', 0, SubmissionState::STATUS_SENT, Handoff::ALERT_NOT_APPLICABLE);
    $viewer = $this->createUser(['view webform handoff records']);
    $other = $this->createUser();
    self::assertNotFalse($viewer);
    self::assertNotFalse($other);

    $access = \Drupal::accessManager();
    $parameters = ['webform_handoff' => $record->id()];
    self::assertTrue($access->checkNamedRoute('entity.webform_handoff.collection', [], $viewer));
    self::assertTrue($access->checkNamedRoute('entity.webform_handoff.canonical', $parameters, $viewer));
    self::assertFalse($access->checkNamedRoute('entity.webform_handoff.collection', [], $other));
    self::assertFalse($access->checkNamedRoute('entity.webform_handoff.canonical', $parameters, $other));
    self::assertFalse($access->checkNamedRoute('webform_handoff.settings', [], $viewer));
  }

  /**
   * Tests the list and its summary.
   */
  public function testList(): void {
    $this->setUpCurrentUser([], ['view webform handoff records']);
    $now = \Drupal::time()->getRequestTime();
    $this->createRecord('WH-OLD2-OLD2', $now - 40 * 86400, SubmissionState::STATUS_SENT, Handoff::ALERT_NOT_APPLICABLE);
    $this->createRecord('WH-FAIL-FAIL', $now - 2 * 86400, SubmissionState::STATUS_FAILED, Handoff::ALERT_PENDING);
    $this->createRecord('WH-NEW2-NEW2', $now - 3600, SubmissionState::STATUS_SENT, Handoff::ALERT_NOT_APPLICABLE);

    $build = \Drupal::entityTypeManager()->getListBuilder('webform_handoff')->render();
    $markup = (string) \Drupal::service('renderer')->renderInIsolation($build);

    // Most recent first.
    $new = strpos($markup, 'WH-NEW2-NEW2');
    $failed = strpos($markup, 'WH-FAIL-FAIL');
    $old = strpos($markup, 'WH-OLD2-OLD2');
    self::assertIsInt($new);
    self::assertIsInt($failed);
    self::assertIsInt($old);
    self::assertLessThan($failed, $new);
    self::assertLessThan($old, $failed);

    // The summary covers the last 30 days.
    self::assertStringContainsString('Submissions: 2', $markup);
    self::assertStringContainsString('Recipient email sent: 1', $markup);
    self::assertStringContainsString('Recipient email not sent: 1', $markup);
    self::assertStringContainsString('1 alert to the site owner is waiting to be sent', $markup);
    self::assertStringContainsString('1 (1 deleted)', $markup);
  }

  /**
   * Tests the detail of a record.
   */
  public function testDetail(): void {
    $record = $this->createRecord('WH-FAIL-FAIL', \Drupal::time()->getRequestTime(), SubmissionState::STATUS_FAILED, Handoff::ALERT_PENDING);
    $controller = HandoffRecordController::create($this->container);
    self::assertSame('WH-FAIL-FAIL', $controller->title($record));

    $build = $controller->view($record);
    $markup = (string) \Drupal::service('renderer')->renderInIsolation($build);
    self::assertStringContainsString('WH-FAIL-FAIL', $markup);
    self::assertStringContainsString('handoff_admin_test', $markup);
    self::assertStringContainsString('Failed', $markup);
    self::assertStringContainsString('Pending', $markup);
    self::assertStringContainsString('application/pdf', $markup);
    self::assertStringContainsString('18 bytes', $markup);
    self::assertStringContainsString('no personal data', $markup);
  }

  /**
   * Creates a record.
   */
  private function createRecord(string $reference, int $created, string $recipient_status, string $alert_status): Handoff {
    $record = Handoff::create([
      'reference' => $reference,
      'webform' => 'handoff_admin_test',
      'created' => $created,
      'recipient_status' => $recipient_status,
      'acknowledgement_status' => $recipient_status === SubmissionState::STATUS_SENT ? SubmissionState::STATUS_SENT : SubmissionState::STATUS_CANCELLED,
      'alert_status' => $alert_status,
    ]);
    $record->setFileOutcomes([['mime_type' => 'application/pdf', 'size' => 18, 'deleted' => TRUE]]);
    $record->save();
    return $record;
  }

}
