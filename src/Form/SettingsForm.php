<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Form;

use Drupal\Component\Utility\EmailValidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\file\FileUsage\FileUsageInterface;
use Drupal\webform_handoff\AlertSender;
use Drupal\webform_handoff\FailureReceipt;
use Drupal\webform_handoff\Hook\HandoffHooks;
use Drupal\webform_handoff\Pdf\PdfImage;
use Drupal\webform_handoff\Pdf\TrueTypeFont;
use Drupal\webform_handoff\ReferenceGenerator;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures Webform Handoff.
 *
 * The texts are stored in the module configuration, so that they can be
 * translated. The contact details and the alert recipients are stored in
 * State: they belong to the site and are not exported with the configuration.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * The configuration name.
   */
  private const CONFIG = 'webform_handoff.settings';

  /**
   * The settings that hold an image of the PDF receipt.
   */
  public const IMAGES = ['pdf_background', 'pdf_header_logo', 'pdf_footer_logo'];

  /**
   * The settings that hold a font of the PDF receipt.
   */
  public const FONTS = ['pdf_font_regular', 'pdf_font_bold'];

  /**
   * Constructs a SettingsForm.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The configuration factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config_manager
   *   The typed configuration manager.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state.
   * @param \Drupal\Component\Utility\EmailValidatorInterface $emailValidator
   *   The email validator.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\file\FileUsage\FileUsageInterface $fileUsage
   *   The file usage service.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    protected StateInterface $state,
    protected EmailValidatorInterface $emailValidator,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected FileUsageInterface $fileUsage,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('state'),
      $container->get('email.validator'),
      $container->get('entity_type.manager'),
      $container->get('file.usage'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'webform_handoff_settings';
  }

  /**
   * {@inheritdoc}
   *
   * @return list<string>
   *   The configuration names.
   */
  protected function getEditableConfigNames(): array {
    return [self::CONFIG];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<mixed>
   *   The form.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $placeholders = $this->t('Available placeholders: @placeholders.', ['@placeholders' => '[reference], [contact], [webform], [date], [nature]']);

    $form['reference'] = [
      '#type' => 'details',
      '#title' => $this->t('References and records'),
      '#open' => TRUE,
    ];
    $form['reference']['reference_prefix'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Reference prefix'),
      '#description' => $this->t('One to eight uppercase letters or digits, for example WH. References look like WH-7K3M-Q9TD.'),
      '#maxlength' => 8,
      '#size' => 10,
      '#required' => TRUE,
      '#config_target' => self::CONFIG . ':reference_prefix',
    ];
    $form['reference']['retention_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Retention period of the records'),
      '#description' => $this->t('Number of days after which the delivery records are deleted by cron. 0 keeps them forever.'),
      '#min' => 0,
      '#step' => 1,
      '#field_suffix' => $this->t('days'),
      '#required' => TRUE,
      '#config_target' => self::CONFIG . ':retention_days',
    ];

    $form['contact'] = [
      '#type' => 'details',
      '#title' => $this->t('Contact and alert'),
      '#open' => TRUE,
    ];
    $form['contact']['contact_details'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Contact details shown to the visitor on failure'),
      '#description' => $this->t('For example a phone number and the opening hours. Shown on the failure screen and in the failure email.'),
      '#rows' => 4,
      '#default_value' => $this->stateString(HandoffHooks::STATE_CONTACT),
    ];
    $form['contact']['alert_recipients'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Alert recipients'),
      '#description' => $this->t('Email addresses that receive the alert when a submission could not be transmitted, separated by commas. The alert contains no personal data.'),
      '#maxlength' => 1024,
      '#default_value' => $this->stateString(AlertSender::STATE_RECIPIENTS),
    ];

    $form['screen'] = [
      '#type' => 'details',
      '#title' => $this->t('Failure screen'),
    ];
    $form['screen']['failure_screen_title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Title'),
      '#config_target' => self::CONFIG . ':failure_screen_title',
    ];
    $form['screen']['failure_screen_message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Message'),
      '#description' => $this->t('Plain text. The reference and the contact details are shown with it.'),
      '#config_target' => self::CONFIG . ':failure_screen_message',
    ];

    $form['visitor'] = [
      '#type' => 'details',
      '#title' => $this->t('Failure email to the visitor'),
    ];
    $form['visitor']['visitor_failure_subject'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Subject'),
      '#config_target' => self::CONFIG . ':visitor_failure_subject',
    ];
    $form['visitor']['visitor_failure_body'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Body'),
      '#description' => $placeholders,
      '#rows' => 8,
      '#config_target' => self::CONFIG . ':visitor_failure_body',
    ];

    $form['alert'] = [
      '#type' => 'details',
      '#title' => $this->t('Alert to the site owner'),
    ];
    $form['alert']['alert_subject'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Subject'),
      '#config_target' => self::CONFIG . ':alert_subject',
    ];
    $form['alert']['alert_body'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Body'),
      '#description' => $this->t('Do not add personal data: the alert is sent to the site owner. @placeholders', ['@placeholders' => $placeholders]),
      '#rows' => 8,
      '#config_target' => self::CONFIG . ':alert_body',
    ];

    $markers = $this->t('Available placeholders: @placeholders.', ['@placeholders' => '[site], [reference], [date]']);
    $zones = [
      'left' => $this->t('Left'),
      'center' => $this->t('Centre'),
      'right' => $this->t('Right'),
    ];
    $form['pdf'] = [
      '#type' => 'details',
      '#title' => $this->t('PDF receipt'),
      '#description' => $this->t('The visitor can save the failure screen as a PDF receipt. It contains the reference, the date of the attempt, the failure texts and the contact details, and no personal data.'),
    ];
    $form['pdf']['page'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Page'),
      '#weight' => 0,
    ];
    $form['pdf']['page']['pdf_page_size'] = [
      '#type' => 'select',
      '#title' => $this->t('Page size'),
      '#options' => [
        'a4' => $this->t('A4'),
        'letter' => $this->t('Letter'),
      ],
      '#config_target' => self::CONFIG . ':pdf_page_size',
    ];
    $form['pdf']['page']['pdf_margin'] = [
      '#type' => 'number',
      '#title' => $this->t('Margins'),
      '#min' => 5,
      '#max' => 50,
      '#field_suffix' => $this->t('mm'),
      '#config_target' => self::CONFIG . ':pdf_margin',
    ];
    $form['pdf']['page']['pdf_font_size'] = [
      '#type' => 'number',
      '#title' => $this->t('Font size'),
      '#min' => 8,
      '#max' => 16,
      '#field_suffix' => $this->t('pt'),
      '#config_target' => self::CONFIG . ':pdf_font_size',
    ];
    $form['pdf']['page']['pdf_accent_color'] = [
      '#type' => 'color',
      '#title' => $this->t('Accent colour'),
      '#description' => $this->t('Used for the title, the frame of the reference and the lines.'),
      '#config_target' => self::CONFIG . ':pdf_accent_color',
    ];
    $form['pdf']['page']['pdf_font_regular'] = $this->fileElement(
      'pdf_font_regular',
      $this->t('Font'),
      $this->t('Optional TrueType font, for example the font of the theme, in a TTF or WOFF file of 1 MB at most. Its license must allow embedding in documents. WOFF2 files and OpenType fonts with PostScript outlines are not supported. Without a font, Helvetica is used.'),
      1,
      'ttf woff',
    );
    $form['pdf']['page']['pdf_font_bold'] = $this->fileElement(
      'pdf_font_bold',
      $this->t('Bold font'),
      $this->t('Used for the title, the headings and the reference, with the font above. Without a bold font, the font above is used for them.'),
      1,
      'ttf woff',
    );
    $form['pdf']['page']['pdf_background'] = $this->fileElement(
      'pdf_background',
      $this->t('Background'),
      $this->t('Optional letterhead drawn on the whole page, for example a scan of the printed letterhead. JPEG, or PNG without transparency, 3 MB at most, with the proportions of the page.'),
      3,
    );
    $form['pdf']['page']['pdf_content_top'] = [
      '#type' => 'number',
      '#title' => $this->t('Top of the content'),
      '#description' => $this->t('Distance from the top of the page to the content, to leave room for the background. 0 places the content below the header.'),
      '#min' => 0,
      '#max' => 200,
      '#field_suffix' => $this->t('mm'),
      '#config_target' => self::CONFIG . ':pdf_content_top',
    ];
    $form['pdf']['page']['pdf_content_bottom'] = [
      '#type' => 'number',
      '#title' => $this->t('Bottom of the content'),
      '#description' => $this->t('Distance from the bottom of the page to the end of the content. 0 stops the content above the footer.'),
      '#min' => 0,
      '#max' => 200,
      '#field_suffix' => $this->t('mm'),
      '#config_target' => self::CONFIG . ':pdf_content_bottom',
    ];

    foreach (['header' => $this->t('Header'), 'footer' => $this->t('Footer')] as $band => $title) {
      $form['pdf'][$band] = [
        '#type' => 'fieldset',
        '#title' => $title,
        '#weight' => $band === 'header' ? 1 : 3,
        '#description' => $band === 'header'
          ? $this->t('Shown at the top of the first page, in three zones. @placeholders', ['@placeholders' => $markers])
          : $this->t('Shown at the bottom of every page, in three zones. @placeholders', ['@placeholders' => $markers]),
      ];
      foreach ($zones as $zone => $label) {
        $form['pdf'][$band]['pdf_' . $band . '_' . $zone] = [
          '#type' => 'textarea',
          '#title' => $this->t('@zone zone', ['@zone' => $label]),
          '#rows' => 2,
          '#config_target' => self::CONFIG . ':pdf_' . $band . '_' . $zone,
        ];
      }
      $form['pdf'][$band]['pdf_' . $band . '_logo'] = $this->fileElement(
        'pdf_' . $band . '_logo',
        $this->t('Logo'),
        $this->t('JPEG, or PNG without transparency, 1 MB at most. Shown above the text of its zone.'),
        1,
      );
      $form['pdf'][$band]['pdf_' . $band . '_logo_position'] = [
        '#type' => 'radios',
        '#title' => $this->t('Zone of the logo'),
        '#options' => $zones,
        '#config_target' => self::CONFIG . ':pdf_' . $band . '_logo_position',
      ];
      $form['pdf'][$band]['pdf_' . $band . '_logo_width'] = [
        '#type' => 'number',
        '#title' => $this->t('Logo width'),
        '#min' => 5,
        '#max' => 150,
        '#field_suffix' => $this->t('mm'),
        '#config_target' => self::CONFIG . ':pdf_' . $band . '_logo_width',
      ];
      $form['pdf'][$band]['pdf_' . $band . '_line'] = [
        '#type' => 'checkbox',
        '#title' => $band === 'header' ? $this->t('Line below the header') : $this->t('Line above the footer'),
        '#config_target' => self::CONFIG . ':pdf_' . $band . '_line',
      ];
    }

    $form['pdf']['body'] = $this->bodyElement($zones, $markers);

    return parent::buildForm($form, $form_state);
  }

  /**
   * Builds the settings of the blocks of the body of the receipt.
   *
   * @param array<string, \Drupal\Core\StringTranslation\TranslatableMarkup> $zones
   *   The alignments and their labels.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $markers
   *   The description of the placeholders.
   *
   * @return array<string, mixed>
   *   The fieldset.
   */
  private function bodyElement(array $zones, TranslatableMarkup $markers): array {
    $labels = [
      'title' => $this->t('Title'),
      'reference' => $this->t('Reference'),
      'date' => $this->t('Date of the attempt'),
      'message' => $this->t('Message'),
      'contact' => $this->t('Contact details'),
      'note' => $this->t('Note'),
    ];
    $element = [
      '#type' => 'fieldset',
      '#title' => $this->t('Body'),
      '#description' => $this->t('Drag the blocks to change their order. The title and the message are the texts of the failure screen.'),
      '#weight' => 2,
    ];
    $element['pdf_blocks'] = [
      '#type' => 'table',
      '#header' => [$this->t('Block'), $this->t('Shown'), $this->t('Alignment'), $this->t('Weight')],
      '#tabledrag' => [
        [
          'action' => 'order',
          'relationship' => 'sibling',
          'group' => 'webform-handoff-block-weight',
        ],
      ],
    ];
    foreach (FailureReceipt::blockSettings($this->config(self::CONFIG)->get('pdf_blocks')) as $weight => $block) {
      $label = $labels[$block['id']] ?? $block['id'];
      $element['pdf_blocks'][$block['id']] = [
        '#attributes' => ['class' => ['draggable']],
        '#weight' => $weight,
        'label' => ['#plain_text' => $label],
        'enabled' => [
          '#type' => 'checkbox',
          '#title' => $this->t('Show the block @block', ['@block' => $label]),
          '#title_display' => 'invisible',
          '#default_value' => $block['enabled'],
        ],
        'align' => [
          '#type' => 'select',
          '#title' => $this->t('Alignment of the block @block', ['@block' => $label]),
          '#title_display' => 'invisible',
          '#options' => $zones,
          '#default_value' => $block['align'],
        ],
        'weight' => [
          '#type' => 'weight',
          '#title' => $this->t('Weight of the block @block', ['@block' => $label]),
          '#title_display' => 'invisible',
          '#delta' => 10,
          '#default_value' => $weight,
          '#attributes' => ['class' => ['webform-handoff-block-weight']],
        ],
      ];
    }
    $element['pdf_note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Text of the note block'),
      '#description' => $this->t('For example the hours of the counter, or what to do with the receipt. @placeholders', ['@placeholders' => $markers]),
      '#rows' => 3,
      '#config_target' => self::CONFIG . ':pdf_note',
    ];
    $element['preview'] = [
      '#type' => 'link',
      '#title' => $this->t('Preview the PDF receipt'),
      '#url' => Url::fromRoute('webform_handoff.receipt_preview'),
      '#attributes' => ['target' => '_blank', 'rel' => 'noopener'],
      '#prefix' => '<p>',
      '#suffix' => '</p>',
    ];
    $element['preview_help'] = [
      '#markup' => $this->t('The preview uses the saved settings and a fictitious reference: save the settings before opening it.'),
      '#prefix' => '<p class="description">',
      '#suffix' => '</p>',
    ];
    return $element;
  }

  /**
   * Returns the blocks of the body chosen in the form, in their order.
   *
   * @return list<array{id: string, enabled: bool, align: string}>|null
   *   The blocks, or NULL when the form holds none.
   */
  private function blocksFromForm(mixed $value): ?array {
    $rows = [];
    foreach (is_array($value) ? $value : [] as $id => $row) {
      if (!is_string($id) || !is_array($row)) {
        continue;
      }
      $rows[] = [
        'id' => $id,
        'enabled' => in_array($row['enabled'] ?? NULL, [1, '1', TRUE], TRUE),
        'align' => $row['align'] ?? NULL,
        'weight' => is_numeric($row['weight'] ?? NULL) ? (int) $row['weight'] : 0,
      ];
    }
    if ($rows === []) {
      return NULL;
    }
    usort($rows, static fn (array $a, array $b): int => $a['weight'] <=> $b['weight']);
    return FailureReceipt::blockSettings($rows);
  }

  /**
   * Builds the upload element of an image or a font of the receipt.
   *
   * @param string $key
   *   The setting of the file.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $title
   *   The title of the element.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   The description of the element.
   * @param int $megabytes
   *   The largest file accepted, in megabytes.
   * @param string $extensions
   *   The extensions accepted, separated by spaces.
   *
   * @return array<string, mixed>
   *   The form element.
   */
  private function fileElement(string $key, TranslatableMarkup $title, TranslatableMarkup $description, int $megabytes, string $extensions = 'png jpg jpeg'): array {
    $file_id = $this->config(self::CONFIG)->get($key);
    return [
      '#type' => 'managed_file',
      '#title' => $title,
      '#description' => $description,
      '#upload_location' => 'public://webform_handoff',
      '#upload_validators' => [
        'FileExtension' => ['extensions' => $extensions],
        'FileSizeLimit' => ['fileLimit' => $megabytes * 1048576],
      ],
      '#default_value' => is_numeric($file_id) && (int) $file_id > 0 ? [(int) $file_id] : [],
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $prefix = $form_state->getValue('reference_prefix');
    if (!is_string($prefix) || preg_match(ReferenceGenerator::PREFIX_PATTERN, $prefix) !== 1) {
      $form_state->setErrorByName('reference_prefix', $this->t('The prefix must contain one to eight uppercase letters or digits.'));
    }

    $retention = $form_state->getValue('retention_days');
    if (!is_numeric($retention) || (int) $retention < 0 || (string) (int) $retention !== (string) $retention) {
      $form_state->setErrorByName('retention_days', $this->t('The retention period must be a whole number of days, 0 or more.'));
    }

    $color = $form_state->getValue('pdf_accent_color');
    if (!is_string($color) || FailureReceipt::parseColor($color) === NULL) {
      $form_state->setErrorByName('pdf_accent_color', $this->t('The accent colour must be written as #RRGGBB.'));
    }

    foreach (self::IMAGES as $key) {
      $image = $this->uploadedFile($form_state->getValue($key));
      if ($image === NULL) {
        continue;
      }
      $uri = $image->getFileUri();
      $content = is_string($uri) && is_file($uri) ? file_get_contents($uri) : FALSE;
      try {
        PdfImage::fromString(is_string($content) ? $content : '');
      }
      catch (\InvalidArgumentException) {
        $form_state->setErrorByName($key, $this->t('The image must be a JPEG image, or a PNG image without transparency, palette or interlacing.'));
      }
    }

    foreach (self::FONTS as $key) {
      $font = $this->uploadedFile($form_state->getValue($key));
      if ($font === NULL) {
        continue;
      }
      $uri = $font->getFileUri();
      $content = is_string($uri) && is_file($uri) ? file_get_contents($uri) : FALSE;
      try {
        TrueTypeFont::fromString(is_string($content) ? $content : '');
      }
      catch (\InvalidArgumentException) {
        $form_state->setErrorByName($key, $this->t('The font must be a TrueType font, in a TTF or WOFF file, whose license allows embedding. WOFF2 files and OpenType fonts with PostScript outlines are not supported.'));
      }
    }

    foreach ($this->splitRecipients($form_state->getValue('alert_recipients')) as $recipient) {
      if (!$this->emailValidator->isValid($recipient)) {
        $form_state->setErrorByName('alert_recipients', $this->t('%recipient is not a valid email address.', ['%recipient' => $recipient]));
      }
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $contact = $form_state->getValue('contact_details');
    $this->state->set(HandoffHooks::STATE_CONTACT, is_string($contact) ? trim($contact) : '');
    $this->state->set(AlertSender::STATE_RECIPIENTS, implode(', ', $this->splitRecipients($form_state->getValue('alert_recipients'))));
    foreach ([...self::IMAGES, ...self::FONTS] as $key) {
      $this->saveFile($key, $this->uploadedFile($form_state->getValue($key)));
    }
    $blocks = $this->blocksFromForm($form_state->getValue('pdf_blocks'));
    if ($blocks !== NULL) {
      $this->config(self::CONFIG)->set('pdf_blocks', $blocks)->save();
    }
    parent::submitForm($form, $form_state);
  }

  /**
   * Returns the file chosen in the form, or NULL.
   */
  private function uploadedFile(mixed $value): ?FileInterface {
    if (is_array($value) && isset($value['fids'])) {
      $value = $value['fids'];
    }
    $file_id = is_array($value) ? reset($value) : $value;
    if (!is_numeric($file_id) || (int) $file_id <= 0) {
      return NULL;
    }
    $file = $this->entityTypeManager->getStorage('file')->load((int) $file_id);
    return $file instanceof FileInterface ? $file : NULL;
  }

  /**
   * Makes a new file permanent and releases the previous one.
   *
   * @param string $key
   *   The setting of the file.
   * @param \Drupal\file\FileInterface|null $file
   *   The chosen file, or NULL for none.
   */
  private function saveFile(string $key, ?FileInterface $file): void {
    $config = $this->config(self::CONFIG);
    $previous = $this->uploadedFile($config->get($key));
    $new_id = $file === NULL ? 0 : (int) $file->id();
    if ($previous !== NULL && (int) $previous->id() !== $new_id) {
      $this->fileUsage->delete($previous, 'webform_handoff', 'webform_handoff_settings', $key);
    }
    if ($file !== NULL && ($previous === NULL || (int) $previous->id() !== $new_id)) {
      $file->setPermanent();
      $file->save();
      $this->fileUsage->add($file, 'webform_handoff', 'webform_handoff_settings', $key);
    }
    $config->set($key, $new_id)->save();
  }

  /**
   * Returns a string value from State.
   */
  private function stateString(string $key): string {
    $value = $this->state->get($key, '');
    return is_string($value) ? $value : '';
  }

  /**
   * Splits a list of recipients separated by commas.
   *
   * @return list<string>
   *   The recipients, without empty entries.
   */
  private function splitRecipients(mixed $value): array {
    if (!is_string($value)) {
      return [];
    }
    return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $recipient): bool => $recipient !== ''));
  }

}
