<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\webform_handoff\Entity\Handoff;

/**
 * Exports the handoff records as CSV or JSON.
 *
 * The records contain no personal data, so the export contains none either.
 * Records are loaded in batches to keep the memory use low.
 */
final class HandoffExporter {

  /**
   * The supported formats.
   */
  public const FORMATS = ['csv', 'json'];

  /**
   * The number of records loaded at once.
   */
  private const BATCH_SIZE = 200;

  /**
   * The exported columns.
   */
  public const COLUMNS = [
    'reference',
    'webform',
    'created',
    'recipient_status',
    'acknowledgement_status',
    'visitor_failure_email',
    'visitor_notice_shown',
    'alert_status',
    'alert_attempts',
    'alert_last_attempt',
    'alert_sent',
    'files_count',
    'files_deleted',
  ];

  /**
   * Constructs a HandoffExporter.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Writes all the records to a stream.
   *
   * @param string $format
   *   The format: csv or json.
   * @param resource $stream
   *   An open, writable stream.
   *
   * @return int
   *   The number of exported records.
   */
  public function export(string $format, $stream): int {
    if (!in_array($format, self::FORMATS, TRUE)) {
      throw new \InvalidArgumentException(sprintf('Unsupported export format "%s".', $format));
    }
    $count = 0;
    if ($format === 'csv') {
      fputcsv($stream, self::COLUMNS, ',', '"', '');
    }
    else {
      fwrite($stream, '[');
    }
    foreach ($this->records() as $record) {
      $row = $this->row($record);
      if ($format === 'csv') {
        $values = [];
        foreach ($row as $value) {
          $values[] = match (TRUE) {
            is_bool($value) => $value ? '1' : '0',
            $value === NULL => '',
            default => (string) $value,
          };
        }
        fputcsv($stream, $values, ',', '"', '');
      }
      else {
        fwrite($stream, ($count > 0 ? ',' : '') . "\n  " . json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
      }
      $count++;
    }
    if ($format === 'json') {
      fwrite($stream, ($count > 0 ? "\n" : '') . "]\n");
    }
    return $count;
  }

  /**
   * Returns the exported values of a record.
   *
   * @return array<string, string|int|bool|null>
   *   The values, keyed by column. Dates are in ISO 8601, NULL when unset.
   */
  public function row(Handoff $record): array {
    $files = $record->getFileOutcomes();
    return [
      'reference' => $record->getReference(),
      'webform' => $record->getStringValue('webform'),
      'created' => $this->date($record->getTimestamp('created')),
      'recipient_status' => $record->getStringValue('recipient_status'),
      'acknowledgement_status' => $record->getStringValue('acknowledgement_status'),
      'visitor_failure_email' => $record->getStringValue('visitor_failure_email'),
      'visitor_notice_shown' => $record->isNoticeShown(),
      'alert_status' => $record->getStringValue('alert_status'),
      'alert_attempts' => $record->getAlertAttempts(),
      'alert_last_attempt' => $this->date($record->getTimestamp('alert_last_attempt')),
      'alert_sent' => $this->date($record->getTimestamp('alert_sent')),
      'files_count' => count($files),
      'files_deleted' => count(array_filter($files, static fn (array $file): bool => $file['deleted'])),
    ];
  }

  /**
   * Returns a file name for an export.
   */
  public static function fileName(string $format, int $timestamp): string {
    return 'webform-handoff-' . gmdate('Ymd-His', $timestamp) . '.' . $format;
  }

  /**
   * Loads the records, oldest first, in batches.
   *
   * @return \Generator<\Drupal\webform_handoff\Entity\Handoff>
   *   The records.
   */
  private function records(): \Generator {
    $storage = $this->entityTypeManager->getStorage('webform_handoff');
    $last_id = 0;
    do {
      $ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('id', $last_id, '>')
        ->sort('id')
        ->range(0, self::BATCH_SIZE)
        ->execute();
      foreach ($storage->loadMultiple($ids) as $record) {
        if ($record instanceof Handoff) {
          yield $record;
        }
      }
      $storage->resetCache($ids);
      if ($ids !== []) {
        $last_id = (int) max($ids);
      }
    } while (count($ids) === self::BATCH_SIZE);
  }

  /**
   * Formats a timestamp in ISO 8601 (UTC), or returns NULL.
   */
  private function date(?int $timestamp): ?string {
    return $timestamp === NULL ? NULL : gmdate('Y-m-d\TH:i:s\Z', $timestamp);
  }

}
