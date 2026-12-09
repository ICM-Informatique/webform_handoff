<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\views\EntityViewsData;
use Drupal\webform_handoff\HandoffAccessControlHandler;
use Drupal\webform_handoff\HandoffListBuilder;
use Drupal\webform_handoff\SubmissionState;

/**
 * The delivery record of a submission.
 *
 * It contains no personal data: no field values, no email addresses, no file
 * names, no IP address and no user agent. It records the reference, the
 * webform, the dates and the result of each step.
 */
#[ContentEntityType(
  id: 'webform_handoff',
  label: new TranslatableMarkup('Handoff record'),
  label_collection: new TranslatableMarkup('Handoff records'),
  label_singular: new TranslatableMarkup('handoff record'),
  label_plural: new TranslatableMarkup('handoff records'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'reference',
  ],
  handlers: [
    'access' => HandoffAccessControlHandler::class,
    'list_builder' => HandoffListBuilder::class,
    'views_data' => EntityViewsData::class,
  ],
  links: [
    'canonical' => '/admin/reports/webform-handoff/{webform_handoff}',
    'collection' => '/admin/reports/webform-handoff',
  ],
  base_table: 'webform_handoff',
  admin_permission: 'administer webform handoff',
)]
final class Handoff extends ContentEntityBase {

  /**
   * The alert is not needed.
   */
  public const ALERT_NOT_APPLICABLE = 'not_applicable';

  /**
   * The alert has not been sent yet.
   */
  public const ALERT_PENDING = 'pending';

  /**
   * The alert was sent.
   */
  public const ALERT_SENT = 'sent';

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\Field\FieldDefinitionInterface>
   *   The base field definitions.
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $delivery_statuses = [
      SubmissionState::STATUS_SENT => 'Sent',
      SubmissionState::STATUS_FAILED => 'Failed',
      SubmissionState::STATUS_NOT_SENT => 'Not sent',
    ];

    $fields['reference'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Reference'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 32)
      ->addConstraint('UniqueField');

    $fields['webform'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Webform'))
      ->setDescription(new TranslatableMarkup('The machine name of the webform.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 32);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Submitted'));

    $fields['recipient_status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Recipient email'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', $delivery_statuses);

    $fields['acknowledgement_status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Acknowledgement email'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', $delivery_statuses + [
        SubmissionState::STATUS_CANCELLED => 'Cancelled',
        SubmissionState::STATUS_NOT_CONFIGURED => 'Not configured',
      ]);

    $fields['visitor_notice_shown'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Failure notice shown to the visitor'))
      ->setDefaultValue(FALSE);

    $fields['visitor_failure_email'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Failure email to the visitor'))
      ->setSetting('allowed_values', [
        'not_applicable' => 'Not applicable',
        SubmissionState::STATUS_SENT => 'Sent',
        SubmissionState::STATUS_FAILED => 'Failed',
      ])
      ->setDefaultValue('not_applicable');

    $fields['alert_status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Alert to the site owner'))
      ->setSetting('allowed_values', [
        self::ALERT_NOT_APPLICABLE => 'Not applicable',
        self::ALERT_PENDING => 'Pending',
        self::ALERT_SENT => 'Sent',
      ])
      ->setDefaultValue(self::ALERT_NOT_APPLICABLE);

    $fields['alert_attempts'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Alert attempts'))
      ->setSetting('unsigned', TRUE)
      ->setDefaultValue(0);

    $fields['alert_last_attempt'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(new TranslatableMarkup('Last alert attempt'));

    $fields['alert_sent'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(new TranslatableMarkup('Alert sent'));

    $fields['files'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Uploaded files'))
      ->setDescription(new TranslatableMarkup('JSON list with, for each uploaded file, its MIME type, its size in bytes and whether it was deleted. Never the file name.'))
      ->setDefaultValue('[]');

    return $fields;
  }

  /**
   * Returns the reference.
   */
  public function getReference(): string {
    $value = $this->get('reference')->value;
    return is_string($value) ? $value : '';
  }

  /**
   * Returns the value of a string or list field.
   */
  public function getStringValue(string $field_name): string {
    $value = $this->get($field_name)->value;
    return is_string($value) ? $value : '';
  }

  /**
   * Returns the label of the value of a list field.
   */
  public function getOptionLabel(string $field_name): string {
    $value = $this->getStringValue($field_name);
    $options = $this->getFieldDefinition($field_name)?->getSetting('allowed_values');
    if (!is_array($options) || !isset($options[$value])) {
      return $value;
    }
    // The field definitions keep the labels as plain strings, so that their
    // storage does not change with the language: they are translated here.
    $label = match ($value) {
      SubmissionState::STATUS_SENT => new TranslatableMarkup('Sent'),
      SubmissionState::STATUS_FAILED => new TranslatableMarkup('Failed'),
      SubmissionState::STATUS_NOT_SENT => new TranslatableMarkup('Not sent'),
      SubmissionState::STATUS_CANCELLED => new TranslatableMarkup('Cancelled'),
      SubmissionState::STATUS_NOT_CONFIGURED => new TranslatableMarkup('Not configured'),
      self::ALERT_NOT_APPLICABLE => new TranslatableMarkup('Not applicable'),
      self::ALERT_PENDING => new TranslatableMarkup('Pending'),
      default => NULL,
    };
    if ($label !== NULL) {
      return (string) $label;
    }
    return is_string($options[$value]) ? $options[$value] : $value;
  }

  /**
   * Returns the value of a timestamp field, or NULL when it is empty.
   */
  public function getTimestamp(string $field_name): ?int {
    $value = $this->get($field_name)->value;
    return is_numeric($value) ? (int) $value : NULL;
  }

  /**
   * Returns the number of alert attempts.
   */
  public function getAlertAttempts(): int {
    $value = $this->get('alert_attempts')->value;
    return is_numeric($value) ? (int) $value : 0;
  }

  /**
   * Tells whether the failure screen was shown to the visitor.
   */
  public function isNoticeShown(): bool {
    return in_array($this->get('visitor_notice_shown')->value, [TRUE, 1, '1'], TRUE);
  }

  /**
   * Sets the file outcomes.
   *
   * @param list<array{mime_type: string, size: int, deleted: bool}> $outcomes
   *   The file outcomes.
   *
   * @return $this
   */
  public function setFileOutcomes(array $outcomes): static {
    $this->set('files', json_encode($outcomes, JSON_THROW_ON_ERROR));
    return $this;
  }

  /**
   * Returns the file outcomes.
   *
   * @return list<array{mime_type: string, size: int, deleted: bool}>
   *   The file outcomes.
   */
  public function getFileOutcomes(): array {
    $outcomes = [];
    $json = $this->get('files')->value;
    $items = is_string($json) ? json_decode($json, TRUE) : NULL;
    foreach (is_array($items) ? $items : [] as $item) {
      if (!is_array($item)) {
        continue;
      }
      $outcomes[] = [
        'mime_type' => is_string($item['mime_type'] ?? NULL) ? $item['mime_type'] : '',
        'size' => is_int($item['size'] ?? NULL) ? $item['size'] : 0,
        'deleted' => ($item['deleted'] ?? FALSE) === TRUE,
      ];
    }
    return $outcomes;
  }

}
