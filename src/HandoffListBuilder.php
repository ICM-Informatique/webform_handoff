<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Url;
use Drupal\webform_handoff\Entity\Handoff;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists the handoff records, most recent first, with a summary.
 */
final class HandoffListBuilder extends EntityListBuilder {

  /**
   * The period of the summary, in days.
   */
  public const SUMMARY_DAYS = 30;

  /**
   * Constructs a HandoffListBuilder.
   *
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   The entity type.
   * @param \Drupal\Core\Entity\EntityStorageInterface $storage
   *   The entity storage.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    protected DateFormatterInterface $dateFormatter,
    protected TimeInterface $time,
  ) {
    parent::__construct($entity_type, $storage);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
      $container->get('date.formatter'),
      $container->get('datetime.time'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array<int|string, int|string>
   *   The record IDs.
   */
  protected function getEntityIds(): array {
    $query = $this->getStorage()->getQuery()
      ->accessCheck(TRUE)
      ->sort('created', 'DESC')
      ->sort('id', 'DESC');
    if ($this->limit !== FALSE) {
      $query->pager($this->limit);
    }
    return $query->execute();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The header.
   */
  public function buildHeader(): array {
    return [
      'reference' => $this->t('Reference'),
      'webform' => $this->t('Webform'),
      'created' => $this->t('Submitted'),
      'recipient' => $this->t('Recipient email'),
      'acknowledgement' => $this->t('Acknowledgement'),
      'alert' => $this->t('Alert'),
      'files' => $this->t('Files'),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The row.
   */
  public function buildRow(EntityInterface $entity): array {
    if (!$entity instanceof Handoff) {
      return [];
    }
    $files = $entity->getFileOutcomes();
    $deleted = count(array_filter($files, static fn (array $file): bool => $file['deleted']));
    $created = $entity->getTimestamp('created');
    return [
      'reference' => $entity->toLink($entity->getReference()),
      'webform' => $entity->getStringValue('webform'),
      'created' => $created === NULL ? '' : $this->dateFormatter->format($created, 'short'),
      'recipient' => $entity->getOptionLabel('recipient_status'),
      'acknowledgement' => $entity->getOptionLabel('acknowledgement_status'),
      'alert' => $entity->getOptionLabel('alert_status'),
      'files' => $this->t('@count (@deleted deleted)', ['@count' => count($files), '@deleted' => $deleted]),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @return array<mixed>
   *   The render array.
   */
  public function render(): array {
    return ['summary' => $this->buildSummary(), 'export' => $this->buildExportLinks()] + parent::render();
  }

  /**
   * Builds the export links, shown only to users who may export.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  private function buildExportLinks(): array {
    $links = [];
    foreach (HandoffExporter::FORMATS as $format) {
      $url = Url::fromRoute('webform_handoff.export', ['format' => $format]);
      if ($url->access()) {
        $links[$format] = [
          'title' => $this->t('Export as @format', ['@format' => strtoupper($format)]),
          'url' => $url,
          'attributes' => ['class' => ['button', 'button--small']],
        ];
      }
    }
    return [
      '#theme' => 'links',
      '#links' => $links,
      '#attributes' => ['class' => ['action-links']],
      '#cache' => ['contexts' => ['user.permissions']],
    ];
  }

  /**
   * Builds the summary of the last days.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  private function buildSummary(): array {
    $since = $this->time->getRequestTime() - self::SUMMARY_DAYS * 86400;
    $total = $this->count([['created', $since, '>=']]);
    $sent = $this->count([['created', $since, '>='], ['recipient_status', SubmissionState::STATUS_SENT, '=']]);
    $pending = $this->count([['alert_status', Handoff::ALERT_PENDING, '=']]);

    $items = [
      $this->t('Submissions: @count', ['@count' => $total]),
      $this->t('Recipient email sent: @count', ['@count' => $sent]),
      $this->t('Recipient email not sent: @count', ['@count' => $total - $sent]),
    ];
    $build = [
      '#type' => 'container',
      // The figures change with every submission.
      '#cache' => ['max-age' => 0],
      'list' => [
        '#theme' => 'item_list',
        '#title' => $this->t('Last @days days', ['@days' => self::SUMMARY_DAYS]),
        '#items' => $items,
      ],
    ];
    if ($pending > 0) {
      $build['pending'] = [
        '#theme' => 'status_messages',
        '#message_list' => [
          'warning' => [
            $this->formatPlural($pending, '1 alert to the site owner is waiting to be sent. It is retried by cron.', '@count alerts to the site owner are waiting to be sent. They are retried by cron.'),
          ],
        ],
        '#status_headings' => ['warning' => $this->t('Warning message')],
      ];
    }
    return $build;
  }

  /**
   * Counts the records that match conditions.
   *
   * @param list<array{0: string, 1: int|string, 2: string}> $conditions
   *   The conditions: field name, value and operator.
   */
  private function count(array $conditions): int {
    $query = $this->getStorage()->getQuery()->accessCheck(TRUE)->count();
    foreach ($conditions as [$field, $value, $operator]) {
      $query->condition($field, $value, $operator);
    }
    return $query->execute();
  }

}
