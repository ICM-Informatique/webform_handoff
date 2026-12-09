<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\webform_handoff\Controller\HandoffExportController;
use Drupal\webform_handoff\Drush\Commands\HandoffCommands;
use Drupal\webform_handoff\Entity\Handoff;
use Drupal\webform_handoff\HandoffExporter;
use Drupal\webform_handoff\SubmissionState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tests the CSV and JSON export of the handoff records.
 */
#[Group('webform_handoff')]
#[RunTestsInSeparateProcesses]
final class ExportTest extends KernelTestBase {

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
   * Tests the CSV export.
   */
  public function testCsv(): void {
    $this->createRecords();
    $lines = [];
    foreach (explode("\n", trim($this->export('csv'))) as $line) {
      $lines[] = str_getcsv($line, ',', '"', '');
    }

    self::assertCount(3, $lines);
    self::assertSame(HandoffExporter::COLUMNS, $lines[0]);
    self::assertSame(
      'WH-AAAA-AAAA|handoff_export_test|2026-12-01T10:00:00Z|sent|sent|not_applicable|0|not_applicable|0|||1|1',
      implode('|', $lines[1]),
    );
    self::assertSame(
      'WH-BBBB-BBBB|handoff_export_test|2026-12-02T10:00:00Z|failed|cancelled|sent|1|sent|2|2026-12-02T10:15:00Z|2026-12-02T10:15:00Z|0|0',
      implode('|', $lines[2]),
    );
  }

  /**
   * Tests the JSON export.
   */
  public function testJson(): void {
    $this->createRecords();
    $data = json_decode($this->export('json'), TRUE, 512, JSON_THROW_ON_ERROR);

    self::assertIsArray($data);
    self::assertCount(2, $data);
    self::assertIsArray($data[1]);
    self::assertSame(HandoffExporter::COLUMNS, array_keys($data[1]));
    self::assertSame('WH-BBBB-BBBB', $data[1]['reference']);
    self::assertTrue($data[1]['visitor_notice_shown']);
    self::assertSame(2, $data[1]['alert_attempts']);
    // Unset dates are NULL in JSON.
    self::assertIsArray($data[0]);
    self::assertNull($data[0]['alert_sent']);

    // An empty export is a valid, empty list.
    foreach (\Drupal::entityTypeManager()->getStorage('webform_handoff')->loadMultiple() as $record) {
      $record->delete();
    }
    self::assertSame([], json_decode($this->export('json'), TRUE, 512, JSON_THROW_ON_ERROR));
  }

  /**
   * Tests that the records are exported in batches.
   */
  public function testBatches(): void {
    for ($i = 1; $i <= 201; $i++) {
      Handoff::create([
        'reference' => sprintf('WH-%04d-AAAA', $i),
        'webform' => 'handoff_export_test',
        'recipient_status' => SubmissionState::STATUS_SENT,
      ])->save();
    }
    $stream = fopen('php://memory', 'w+b');
    self::assertNotFalse($stream);
    self::assertSame(201, \Drupal::service('webform_handoff.exporter')->export('csv', $stream));
    fclose($stream);
  }

  /**
   * Tests the download and the access to it.
   */
  public function testDownload(): void {
    $this->createRecords();
    $exporter = $this->createUser(['view webform handoff records', 'export webform handoff records']);
    $viewer = $this->createUser(['view webform handoff records']);
    $access = \Drupal::accessManager();
    self::assertTrue($access->checkNamedRoute('webform_handoff.export', ['format' => 'csv'], $exporter));
    self::assertFalse($access->checkNamedRoute('webform_handoff.export', ['format' => 'csv'], $viewer));

    $controller = HandoffExportController::create($this->container);
    $response = $controller->download('csv');
    self::assertStringStartsWith('attachment; filename="webform-handoff-', (string) $response->headers->get('Content-Disposition'));
    self::assertStringEndsWith('.csv"', (string) $response->headers->get('Content-Disposition'));
    self::assertSame('text/csv; charset=utf-8', $response->headers->get('Content-Type'));
    ob_start();
    $response->sendContent();
    $content = (string) ob_get_clean();
    self::assertStringContainsString('WH-BBBB-BBBB', $content);

    $this->expectException(NotFoundHttpException::class);
    $controller->download('xml');
  }

  /**
   * Tests that the export links are shown only to users who may export.
   */
  public function testListLinks(): void {
    $this->setUpCurrentUser([], ['view webform handoff records']);
    self::assertStringNotContainsString('Export as CSV', $this->renderList());

    $this->setUpCurrentUser([], ['view webform handoff records', 'export webform handoff records']);
    $markup = $this->renderList();
    self::assertStringContainsString('Export as CSV', $markup);
    self::assertStringContainsString('Export as JSON', $markup);
  }

  /**
   * Tests the Drush command.
   */
  public function testDrushCommand(): void {
    if (!class_exists('Drush\Commands\DrushCommands')) {
      self::markTestSkipped('Drush is not installed.');
    }
    $this->createRecords();
    $file = sys_get_temp_dir() . '/webform-handoff-' . getmypid() . '.json';
    $command = HandoffCommands::create($this->container);
    self::assertSame(0, $command->export(['format' => 'json', 'output' => $file]));
    $data = json_decode((string) file_get_contents($file), TRUE, 512, JSON_THROW_ON_ERROR);
    unlink($file);
    self::assertIsArray($data);
    self::assertCount(2, $data);

    $this->expectException(\InvalidArgumentException::class);
    $command->export(['format' => 'xml', 'output' => '']);
  }

  /**
   * Creates two records.
   */
  private function createRecords(): void {
    $sent = Handoff::create([
      'reference' => 'WH-AAAA-AAAA',
      'webform' => 'handoff_export_test',
      'created' => 1796119200,
      'recipient_status' => SubmissionState::STATUS_SENT,
      'acknowledgement_status' => SubmissionState::STATUS_SENT,
      'visitor_failure_email' => 'not_applicable',
      'alert_status' => Handoff::ALERT_NOT_APPLICABLE,
    ]);
    $sent->setFileOutcomes([['mime_type' => 'application/pdf', 'size' => 18, 'deleted' => TRUE]]);
    $sent->save();

    Handoff::create([
      'reference' => 'WH-BBBB-BBBB',
      'webform' => 'handoff_export_test',
      'created' => 1796205600,
      'recipient_status' => SubmissionState::STATUS_FAILED,
      'acknowledgement_status' => SubmissionState::STATUS_CANCELLED,
      'visitor_failure_email' => 'sent',
      'visitor_notice_shown' => TRUE,
      'alert_status' => Handoff::ALERT_SENT,
      'alert_attempts' => 2,
      'alert_last_attempt' => 1796206500,
      'alert_sent' => 1796206500,
    ])->save();
  }

  /**
   * Returns the export in a format.
   */
  private function export(string $format): string {
    $stream = fopen('php://memory', 'w+b');
    self::assertNotFalse($stream);
    \Drupal::service('webform_handoff.exporter')->export($format, $stream);
    rewind($stream);
    $content = (string) stream_get_contents($stream);
    fclose($stream);
    return $content;
  }

  /**
   * Renders the list of the records.
   */
  private function renderList(): string {
    $build = \Drupal::entityTypeManager()->getListBuilder('webform_handoff')->render();
    return (string) \Drupal::service('renderer')->renderInIsolation($build);
  }

}
