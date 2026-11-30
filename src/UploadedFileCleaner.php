<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\webform\WebformSubmissionInterface;
use Psr\Log\LoggerInterface;

/**
 * Deletes the files uploaded with a submission.
 *
 * The files are deleted on disk and in the database with the core File API,
 * whatever the result of the emails. Only their MIME type and size are
 * returned: never their name.
 */
final class UploadedFileCleaner {

  /**
   * Constructs an UploadedFileCleaner.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Deletes the files uploaded with a submission.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $submission
   *   The submission.
   * @param string $reference
   *   The reference of the submission, used in the log on failure.
   *
   * @return list<array{mime_type: string, size: int, deleted: bool}>
   *   One outcome per file.
   */
  public function deleteUploadedFiles(WebformSubmissionInterface $submission, string $reference): array {
    $fids = $this->getFileIds($submission);
    if ($fids === []) {
      return [];
    }
    $storage = $this->entityTypeManager->getStorage('file');
    $outcomes = [];
    foreach ($storage->loadMultiple($fids) as $fid => $file) {
      $outcome = [
        'mime_type' => (string) $file->getMimeType(),
        'size' => (int) $file->getSize(),
        'deleted' => FALSE,
      ];
      try {
        $file->delete();
        $outcome['deleted'] = $storage->load($fid) === NULL;
      }
      catch (\Throwable) {
        $outcome['deleted'] = FALSE;
      }
      if (!$outcome['deleted']) {
        $this->logger->error('An uploaded file of the submission @reference could not be deleted.', ['@reference' => $reference]);
      }
      $outcomes[] = $outcome;
    }
    return $outcomes;
  }

  /**
   * Returns the IDs of the files uploaded with a submission.
   *
   * @return list<int>
   *   The file IDs.
   */
  private function getFileIds(WebformSubmissionInterface $submission): array {
    $fids = [];
    foreach ($submission->getWebform()->getElementsManagedFiles() as $key) {
      if (!is_string($key)) {
        continue;
      }
      $value = $submission->getElementData($key);
      foreach (is_array($value) ? $value : [$value] as $fid) {
        if (is_numeric($fid) && (int) $fid > 0) {
          $fids[] = (int) $fid;
        }
      }
    }
    return array_values(array_unique($fids));
  }

}
