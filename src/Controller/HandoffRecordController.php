<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\webform_handoff\Entity\Handoff;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows the detail of a handoff record.
 */
final class HandoffRecordController extends ControllerBase {

  /**
   * Constructs a HandoffRecordController.
   *
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   */
  public function __construct(
    protected DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('date.formatter'),
    );
  }

  /**
   * Returns the title of the record page.
   */
  public function title(Handoff $webform_handoff): string {
    return $webform_handoff->getReference();
  }

  /**
   * Shows a record.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function view(Handoff $webform_handoff): array {
    $record = $webform_handoff;
    $attempts = $record->getAlertAttempts();
    $rows = [
      [$this->t('Reference'), $record->getReference()],
      [$this->t('Webform'), $record->getStringValue('webform')],
      [$this->t('Submitted'), $this->date($record->getTimestamp('created'))],
      [$this->t('Recipient email'), $record->getOptionLabel('recipient_status')],
      [$this->t('Acknowledgement email'), $record->getOptionLabel('acknowledgement_status')],
      [$this->t('Failure email to the visitor'), $record->getOptionLabel('visitor_failure_email')],
      [$this->t('Failure screen shown to the visitor'), $record->isNoticeShown() ? $this->t('Yes') : $this->t('No')],
      [$this->t('Alert to the site owner'), $record->getOptionLabel('alert_status')],
      [$this->t('Alert attempts'), (string) $attempts],
      [$this->t('Last alert attempt'), $this->date($record->getTimestamp('alert_last_attempt'))],
      [$this->t('Alert sent'), $this->date($record->getTimestamp('alert_sent'))],
    ];

    $build = [
      '#cache' => ['max-age' => 0],
    ];
    $build['record'] = [
      '#type' => 'table',
      '#rows' => array_map(static fn (array $row): array => [
        ['data' => $row[0], 'header' => TRUE],
        $row[1],
      ], $rows),
    ];

    $file_rows = [];
    foreach ($record->getFileOutcomes() as $file) {
      $file_rows[] = [
        $file['mime_type'],
        ByteSizeMarkup::create($file['size']),
        $file['deleted'] ? $this->t('Yes') : $this->t('No'),
      ];
    }
    $build['files'] = [
      '#type' => 'table',
      '#caption' => $this->t('Uploaded files'),
      '#header' => [$this->t('Type'), $this->t('Size'), $this->t('Deleted')],
      '#rows' => $file_rows,
      '#empty' => $this->t('No file was uploaded.'),
    ];
    $build['notice'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('This record contains no personal data: no field values, no email addresses and no file names.'),
    ];
    return $build;
  }

  /**
   * Formats a timestamp, or returns a dash when it is empty.
   */
  private function date(?int $timestamp): string {
    return $timestamp === NULL ? '-' : $this->dateFormatter->format($timestamp, 'short');
  }

}
