<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\file\FileInterface;
use Drupal\webform_handoff\Hook\HandoffHooks;
use Drupal\webform_handoff\Pdf\FontMetrics;
use Drupal\webform_handoff\Pdf\PdfImage;
use Drupal\webform_handoff\Pdf\PdfWriter;

/**
 * Builds the PDF receipt of a submission that could not be transmitted.
 *
 * The receipt contains the reference, the date of the attempt, the failure
 * texts and the contact details of the site, with the header, footer, logo
 * and style of the module settings. It contains no personal data.
 */
final class FailureReceipt {

  use StringTranslationTrait;

  /**
   * Points per millimetre.
   */
  private const MM = 72 / 25.4;

  /**
   * The page sizes, in points.
   */
  public const PAGE_SIZES = [
    'a4' => [595.28, 841.89],
    'letter' => [612.0, 792.0],
  ];

  /**
   * The accent colour used when the setting is not a colour.
   */
  private const DEFAULT_ACCENT = [31, 92, 153];

  /**
   * The colour of the secondary texts.
   */
  private const GREY = [96, 96, 96];

  /**
   * The colour of the main texts.
   */
  private const BLACK = [0, 0, 0];

  /**
   * The writer of the document being built.
   */
  private PdfWriter $writer;

  /**
   * The current position, from the top of the page.
   */
  private float $y = 0;

  /**
   * The left margin, in points.
   */
  private float $left = 0;

  /**
   * The available width, in points.
   */
  private float $contentWidth = 0;

  /**
   * The lowest position of the content, above the footer.
   */
  private float $bottom = 0;

  /**
   * The footer lines.
   *
   * @var list<string>
   */
  private array $footer = [];

  /**
   * The base font size.
   */
  private float $fontSize = 11;

  /**
   * The accent colour.
   *
   * @var array{0: int, 1: int, 2: int}
   */
  private array $accent = self::DEFAULT_ACCENT;

  /**
   * Constructs a FailureReceipt.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly StateInterface $state,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * Returns the file name of the receipt of a reference.
   */
  public static function fileName(string $reference): string {
    return preg_replace('/[^A-Za-z0-9-]/', '', $reference) . '.pdf';
  }

  /**
   * Formats the date of an attempt, as shown on the screen and in the PDF.
   */
  public function formatDate(int $timestamp): string {
    return $this->dateFormatter->format($timestamp, 'short');
  }

  /**
   * Builds the PDF receipt.
   *
   * @param string $reference
   *   The submission reference.
   * @param int $timestamp
   *   The date of the attempt.
   *
   * @return string
   *   The PDF document.
   */
  public function build(string $reference, int $timestamp): string {
    $config = $this->configFactory->get('webform_handoff.settings');
    $site = $this->configFactory->get('system.site')->get('name');
    $date = $this->formatDate($timestamp);
    $markers = [
      '[site]' => is_string($site) ? $site : '',
      '[reference]' => $reference,
      '[date]' => $date,
    ];

    $size = self::PAGE_SIZES[$this->string($config->get('pdf_page_size'))] ?? self::PAGE_SIZES['a4'];
    $margin = $this->integer($config->get('pdf_margin'), 20, 5, 50) * self::MM;
    $this->fontSize = $this->integer($config->get('pdf_font_size'), 11, 8, 16);
    $this->accent = self::parseColor($this->string($config->get('pdf_accent_color'))) ?? self::DEFAULT_ACCENT;
    $this->writer = new PdfWriter($size[0], $size[1]);
    $this->left = $margin;
    $this->contentWidth = $size[0] - 2 * $margin;
    $this->y = $margin;

    // The footer is drawn on every page, at the bottom.
    $this->footer = FontMetrics::wrap(FontMetrics::encode(strtr($this->string($config->get('pdf_footer')), $markers)), FALSE, $this->fontSize * 0.8, $this->contentWidth);
    $this->footer = array_values(array_filter($this->footer, static fn (string $line): bool => $line !== ''));
    $footer_height = $this->footer === [] ? 0 : count($this->footer) * $this->fontSize * 0.8 * 1.4 + 8;
    $this->bottom = $size[1] - $margin - $footer_height - 12;

    $this->header($config->get('pdf_logo'), $this->integer($config->get('pdf_logo_width'), 40, 10, 100) * self::MM, strtr($this->string($config->get('pdf_header')), $markers));
    $this->paragraph($this->string($config->get('failure_screen_title')), TRUE, $this->fontSize * 1.6, $this->accent);
    $this->y += $this->fontSize * 0.6;
    $this->referenceBox($reference);
    $this->paragraph((string) $this->t('Date of the attempt: @date', ['@date' => $date]), FALSE, $this->fontSize, self::BLACK);
    $this->y += $this->fontSize;
    $this->paragraph($this->string($config->get('failure_screen_message')), FALSE, $this->fontSize, self::BLACK);
    $contact = $this->state->get(HandoffHooks::STATE_CONTACT, '');
    if (is_string($contact) && trim($contact) !== '') {
      $this->y += $this->fontSize;
      $this->paragraph((string) $this->t('Contact'), TRUE, $this->fontSize * 1.1, $this->accent);
      $this->paragraph($contact, FALSE, $this->fontSize, self::BLACK);
    }
    $this->drawFooter();

    return $this->writer->output((string) $this->t('Reference @reference', ['@reference' => $reference]), $timestamp);
  }

  /**
   * Draws the header: the logo, the header text and a line below.
   */
  private function header(mixed $logo_id, float $logo_width, string $text): void {
    $top = $this->y;
    $text_left = $this->left;
    $logo_bottom = $top;
    $logo = $this->loadLogo($logo_id);
    if ($logo !== NULL) {
      $height = $logo_width * $logo->height / $logo->width;
      $max_height = 30 * self::MM;
      if ($height > $max_height) {
        $logo_width = $logo_width * $max_height / $height;
        $height = $max_height;
      }
      $this->writer->image($logo, $this->left, $top, $logo_width, $height);
      $logo_bottom = $top + $height;
      $text_left = $this->left + $logo_width + 6 * self::MM;
    }
    $lines = array_values(array_filter(
      FontMetrics::wrap(FontMetrics::encode(trim($text)), FALSE, $this->fontSize * 0.9, $this->left + $this->contentWidth - $text_left),
      static fn (string $line): bool => $line !== '',
    ));
    $line_height = $this->fontSize * 0.9 * 1.4;
    $text_bottom = $top;
    foreach ($lines as $index => $line) {
      $text_bottom = $top + ($index + 1) * $line_height;
      $this->writer->text($text_left, $text_bottom - $line_height * 0.3, $line, $index === 0, $this->fontSize * 0.9, $index === 0 ? self::BLACK : self::GREY);
    }
    if ($logo === NULL && $lines === []) {
      return;
    }
    $this->y = max($logo_bottom, $text_bottom) + 4 * self::MM;
    $this->writer->line($this->left, $this->y, $this->left + $this->contentWidth, $this->y, $this->accent, 1);
    $this->y += 8 * self::MM;
  }

  /**
   * Writes a paragraph, wrapped to the content width.
   *
   * @param string $text
   *   The text, in UTF-8.
   * @param bool $bold
   *   Whether the text is bold.
   * @param float $size
   *   The font size.
   * @param array{0: int, 1: int, 2: int} $color
   *   The colour.
   */
  private function paragraph(string $text, bool $bold, float $size, array $color): void {
    $line_height = $size * 1.35;
    foreach (FontMetrics::wrap(FontMetrics::encode(trim($text)), $bold, $size, $this->contentWidth) as $line) {
      $this->makeRoom($line_height);
      $this->y += $line_height;
      if ($line !== '') {
        $this->writer->text($this->left, $this->y - $line_height * 0.25, $line, $bold, $size, $color);
      }
    }
  }

  /**
   * Draws the reference, in a framed box.
   */
  private function referenceBox(string $reference): void {
    $label_size = $this->fontSize;
    $reference_size = $this->fontSize * 1.6;
    $padding = 4 * self::MM;
    $height = $padding * 2 + $label_size * 1.4 + $reference_size * 1.2;
    $this->makeRoom($height);
    $fill = array_map(static fn (int $value): int => (int) round($value + (255 - $value) * 0.88), $this->accent);
    $this->writer->rectangle($this->left, $this->y, $this->contentWidth, $height, [$fill[0], $fill[1], $fill[2]], $this->accent, 1);
    $this->writer->text($this->left + $padding, $this->y + $padding + $label_size, FontMetrics::encode((string) $this->t('Your reference:')), FALSE, $label_size, self::GREY);
    $this->writer->text($this->left + $padding, $this->y + $padding + $label_size * 1.4 + $reference_size, FontMetrics::encode($reference), TRUE, $reference_size, self::BLACK);
    $this->y += $height + 6 * self::MM;
  }

  /**
   * Starts a new page when the next element does not fit.
   */
  private function makeRoom(float $height): void {
    if ($this->y + $height <= $this->bottom) {
      return;
    }
    $this->drawFooter();
    $this->writer->addPage();
    $this->y = $this->left;
  }

  /**
   * Draws the footer of the current page.
   */
  private function drawFooter(): void {
    if ($this->footer === []) {
      return;
    }
    $size = $this->fontSize * 0.8;
    $line_height = $size * 1.4;
    $top = $this->writer->height - $this->left - count($this->footer) * $line_height;
    $this->writer->line($this->left, $top - 6, $this->left + $this->contentWidth, $top - 6, $this->accent, 0.5);
    foreach ($this->footer as $index => $line) {
      $this->writer->text($this->left, $top + ($index + 1) * $line_height - $line_height * 0.25, $line, FALSE, $size, self::GREY);
    }
  }

  /**
   * Loads the logo, or returns NULL when there is none or it is unusable.
   */
  private function loadLogo(mixed $file_id): ?PdfImage {
    if (!is_numeric($file_id) || (int) $file_id <= 0) {
      return NULL;
    }
    $file = $this->entityTypeManager->getStorage('file')->load((int) $file_id);
    if (!$file instanceof FileInterface) {
      return NULL;
    }
    $uri = $file->getFileUri();
    $content = is_string($uri) && is_file($uri) ? file_get_contents($uri) : FALSE;
    if (!is_string($content)) {
      return NULL;
    }
    try {
      return PdfImage::fromString($content);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
  }

  /**
   * Parses a colour written as #RRGGBB.
   *
   * @return array{0: int, 1: int, 2: int}|null
   *   The colour, or NULL when the value is not a colour.
   */
  public static function parseColor(string $value): ?array {
    if (preg_match('/^#([0-9a-fA-F]{2})([0-9a-fA-F]{2})([0-9a-fA-F]{2})$/', $value, $matches) !== 1) {
      return NULL;
    }
    return [(int) hexdec($matches[1]), (int) hexdec($matches[2]), (int) hexdec($matches[3])];
  }

  /**
   * Returns a configuration value as a string.
   */
  private function string(mixed $value): string {
    return is_string($value) ? $value : '';
  }

  /**
   * Returns a configuration value as an integer within limits.
   */
  private function integer(mixed $value, int $default, int $min, int $max): int {
    return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
  }

}
