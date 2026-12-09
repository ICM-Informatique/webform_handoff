<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\file\FileInterface;
use Drupal\webform_handoff\Hook\HandoffHooks;
use Drupal\webform_handoff\Pdf\FontMetrics;
use Drupal\webform_handoff\Pdf\PdfImage;
use Drupal\webform_handoff\Pdf\PdfWriter;
use Drupal\webform_handoff\Pdf\TrueTypeFont;

/**
 * Builds the PDF receipt of a submission that could not be transmitted.
 *
 * The receipt contains the reference, the date of the attempt, the failure
 * texts and the contact details of the site, in the order, with the header,
 * footer, logos, fonts and style of the module settings. It contains no
 * personal data.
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
   * The zones of the header and the footer.
   */
  public const ZONES = ['left', 'center', 'right'];

  /**
   * The blocks of the body, in their default order.
   */
  public const BLOCKS = ['title', 'reference', 'date', 'message', 'contact', 'note'];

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
   * The top of the content on the following pages.
   */
  private float $top = 0;

  /**
   * The lowest position of the content, above the footer.
   */
  private float $bottom = 0;

  /**
   * The background image, drawn on every page.
   */
  private ?PdfImage $background = NULL;

  /**
   * The footer, drawn on every page.
   *
   * @var array{height: float, zones: list<array{x: float, width: float, align: string, logo: ?\Drupal\webform_handoff\Pdf\PdfImage, logo_width: float, logo_height: float, lines: list<string>, size: float, height: float}>}
   */
  private array $footer = ['height' => 0, 'zones' => []];

  /**
   * Whether a line is drawn above the footer.
   */
  private bool $footerLine = FALSE;

  /**
   * The embedded font of the regular text, or NULL for Helvetica.
   */
  private ?TrueTypeFont $regularFont = NULL;

  /**
   * The embedded font of the bold text, or NULL for Helvetica-Bold.
   */
  private ?TrueTypeFont $boldFont = NULL;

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
    $this->background = $this->loadImage($config->get('pdf_background'));
    $this->writer = new PdfWriter($size[0], $size[1]);
    // The bold font is used only with a regular font; without its own file,
    // the bold text uses the regular font.
    $this->regularFont = $this->loadFont($config->get('pdf_font_regular'));
    $this->boldFont = $this->regularFont === NULL ? NULL : ($this->loadFont($config->get('pdf_font_bold')) ?? $this->regularFont);
    $this->writer->setFonts($this->regularFont, $this->boldFont);
    $this->left = $margin;
    $this->contentWidth = $size[0] - 2 * $margin;
    $this->drawBackground();

    // The header, at the top of the first page.
    $header = $this->band('header', $config, $markers, $this->fontSize * 0.85, 30 * self::MM);
    $this->drawBand($header, $margin);
    $this->y = $margin + $header['height'];
    if ($header['height'] > 0 && $config->get('pdf_header_line') === TRUE) {
      $this->y += 4 * self::MM;
      $this->writer->line($this->left, $this->y, $this->left + $this->contentWidth, $this->y, $this->accent, 1);
    }
    $this->y += $header['height'] > 0 ? 8 * self::MM : 0;
    $this->top = $margin;
    $content_top = $this->integer($config->get('pdf_content_top'), 0, 0, 200) * self::MM;
    if ($content_top > 0) {
      $this->top = $content_top;
      $this->y = $content_top;
    }

    // The footer, at the bottom of every page.
    $this->footer = $this->band('footer', $config, $markers, $this->fontSize * 0.8, 20 * self::MM);
    $this->footerLine = $this->footer['height'] > 0 && $config->get('pdf_footer_line') === TRUE;
    $footer_top = $size[1] - $margin - $this->footer['height'];
    $this->bottom = $this->footer['height'] > 0 ? $footer_top - 8 * self::MM : $size[1] - $margin;
    $content_bottom = $this->integer($config->get('pdf_content_bottom'), 0, 0, 200) * self::MM;
    if ($content_bottom > 0) {
      $this->bottom = $size[1] - $content_bottom;
    }

    foreach (self::blockSettings($config->get('pdf_blocks')) as $block) {
      if ($block['enabled']) {
        $this->drawBlock($block['id'], $block['align'], $config, $markers);
      }
    }
    $this->drawFooter();

    return $this->writer->output((string) $this->t('Reference @reference', ['@reference' => $reference]), $timestamp);
  }

  /**
   * Returns the blocks of the body, in their order.
   *
   * Unknown and repeated blocks are ignored. The blocks missing from the
   * settings follow the others, hidden; without settings, the default order
   * is used, with every block but the note shown.
   *
   * @param mixed $value
   *   The value of the pdf_blocks setting.
   *
   * @return list<array{id: string, enabled: bool, align: string}>
   *   The blocks.
   */
  public static function blockSettings(mixed $value): array {
    $blocks = [];
    foreach (is_array($value) ? $value : [] as $block) {
      if (!is_array($block)) {
        continue;
      }
      $id = $block['id'] ?? NULL;
      if (!is_string($id) || !in_array($id, self::BLOCKS, TRUE) || isset($blocks[$id])) {
        continue;
      }
      $align = $block['align'] ?? NULL;
      $blocks[$id] = [
        'id' => $id,
        'enabled' => ($block['enabled'] ?? FALSE) === TRUE,
        'align' => is_string($align) && in_array($align, self::ZONES, TRUE) ? $align : 'left',
      ];
    }
    $configured = $blocks !== [];
    foreach (self::BLOCKS as $id) {
      if (!isset($blocks[$id])) {
        $blocks[$id] = [
          'id' => $id,
          'enabled' => !$configured && $id !== 'note',
          'align' => 'left',
        ];
      }
    }
    return array_values($blocks);
  }

  /**
   * Draws a block of the body.
   *
   * @param string $id
   *   The block.
   * @param string $align
   *   The alignment: left, center or right.
   * @param \Drupal\Core\Config\ImmutableConfig $config
   *   The settings.
   * @param array<string, string> $markers
   *   The placeholders and their values.
   */
  private function drawBlock(string $id, string $align, ImmutableConfig $config, array $markers): void {
    switch ($id) {
      case 'title':
        $this->paragraph($this->string($config->get('failure_screen_title')), TRUE, $this->fontSize * 1.6, $this->accent, $align);
        $this->y += $this->fontSize * 0.6;
        break;

      case 'reference':
        $this->referenceBox($markers['[reference]'], $align);
        break;

      case 'date':
        $this->paragraph((string) $this->t('Date of the attempt: @date', ['@date' => $markers['[date]']]), FALSE, $this->fontSize, self::BLACK, $align);
        $this->y += $this->fontSize;
        break;

      case 'message':
        $this->paragraph($this->string($config->get('failure_screen_message')), FALSE, $this->fontSize, self::BLACK, $align);
        $this->y += $this->fontSize;
        break;

      case 'contact':
        $contact = $this->state->get(HandoffHooks::STATE_CONTACT, '');
        if (is_string($contact) && trim($contact) !== '') {
          $this->paragraph((string) $this->t('Contact'), TRUE, $this->fontSize * 1.1, $this->accent, $align);
          $this->paragraph($contact, FALSE, $this->fontSize, self::BLACK, $align);
          $this->y += $this->fontSize;
        }
        break;

      case 'note':
        $note = trim(strtr($this->string($config->get('pdf_note')), $markers));
        if ($note !== '') {
          $this->paragraph($note, FALSE, $this->fontSize, self::BLACK, $align);
          $this->y += $this->fontSize;
        }
        break;
    }
  }

  /**
   * Lays out the header or the footer in three zones.
   *
   * Each zone holds its text and, when the logo of the band is placed in it,
   * the logo above the text. With content on both sides of a centred zone,
   * the three zones have the same width, so that the centre stays centred.
   *
   * @param string $band
   *   The band: header or footer.
   * @param \Drupal\Core\Config\ImmutableConfig $config
   *   The settings.
   * @param array<string, string> $markers
   *   The placeholders and their values.
   * @param float $size
   *   The font size of the text.
   * @param float $max_logo_height
   *   The maximum height of the logo, in points.
   *
   * @return array{height: float, zones: list<array{x: float, width: float, align: string, logo: ?\Drupal\webform_handoff\Pdf\PdfImage, logo_width: float, logo_height: float, lines: list<string>, size: float, height: float}>}
   *   The height of the band and its zones.
   */
  private function band(string $band, ImmutableConfig $config, array $markers, float $size, float $max_logo_height): array {
    $logo = $this->loadImage($config->get('pdf_' . $band . '_logo'));
    $logo_zone = $this->string($config->get('pdf_' . $band . '_logo_position'));
    if (!in_array($logo_zone, self::ZONES, TRUE)) {
      $logo_zone = 'left';
    }
    $texts = [];
    $used = [];
    foreach (self::ZONES as $zone) {
      $texts[$zone] = trim(strtr($this->string($config->get('pdf_' . $band . '_' . $zone)), $markers));
      $used[$zone] = $texts[$zone] !== '' || ($logo !== NULL && $logo_zone === $zone);
    }
    if (!$used['left'] && !$used['center'] && !$used['right']) {
      return ['height' => 0, 'zones' => []];
    }

    if (!$used['left'] && !$used['right']) {
      $widths = ['left' => 0, 'center' => $this->contentWidth, 'right' => 0];
    }
    elseif (!$used['center']) {
      $widths = ['left' => $this->contentWidth / 2, 'center' => 0, 'right' => $this->contentWidth / 2];
    }
    else {
      $third = $this->contentWidth / 3;
      $widths = ['left' => $third, 'center' => $third, 'right' => $third];
    }
    $positions = [
      'left' => $this->left,
      'center' => $this->left + ($this->contentWidth - $widths['center']) / 2,
      'right' => $this->left + $this->contentWidth - $widths['right'],
    ];

    $zones = [];
    $height = 0;
    foreach (self::ZONES as $zone) {
      if (!$used[$zone]) {
        continue;
      }
      $width = $widths[$zone];
      $zone_logo = $logo_zone === $zone ? $logo : NULL;
      $logo_width = 0;
      $logo_height = 0;
      if ($zone_logo !== NULL) {
        $logo_width = min($this->integer($config->get('pdf_' . $band . '_logo_width'), 40, 5, 150) * self::MM, $width);
        $logo_height = $logo_width * $zone_logo->height / $zone_logo->width;
        if ($logo_height > $max_logo_height) {
          $logo_width *= $max_logo_height / $logo_height;
          $logo_height = $max_logo_height;
        }
      }
      $lines = $texts[$zone] === '' ? [] : $this->wrap(FontMetrics::encode($texts[$zone]), FALSE, $size, $width);
      $gap = $logo_height > 0 && $lines !== [] ? 2 * self::MM : 0;
      $zone_height = $logo_height + $gap + count($lines) * $size * 1.4;
      $height = max($height, $zone_height);
      $zones[] = [
        'x' => $positions[$zone],
        'width' => $width,
        'align' => $zone,
        'logo' => $zone_logo,
        'logo_width' => $logo_width,
        'logo_height' => $logo_height,
        'lines' => $lines,
        'size' => $size,
        'height' => $zone_height,
      ];
    }
    return ['height' => $height, 'zones' => $zones];
  }

  /**
   * Draws a header or footer band.
   *
   * @param array{height: float, zones: list<array{x: float, width: float, align: string, logo: ?\Drupal\webform_handoff\Pdf\PdfImage, logo_width: float, logo_height: float, lines: list<string>, size: float, height: float}>} $band
   *   The band, from band().
   * @param float $top
   *   The top of the band, from the top of the page.
   * @param bool $middle
   *   Whether the zones are centred vertically in the band, instead of
   *   aligned at its top.
   */
  private function drawBand(array $band, float $top, bool $middle = FALSE): void {
    foreach ($band['zones'] as $zone) {
      $y = $middle ? $top + ($band['height'] - $zone['height']) / 2 : $top;
      if ($zone['logo'] !== NULL) {
        $this->writer->image($zone['logo'], $this->align($zone, $zone['logo_width']), $y, $zone['logo_width'], $zone['logo_height']);
        $y += $zone['logo_height'] + ($zone['lines'] !== [] ? 2 * self::MM : 0);
      }
      $line_height = $zone['size'] * 1.4;
      foreach ($zone['lines'] as $line) {
        $y += $line_height;
        if ($line !== '') {
          $width = $this->width($line, FALSE, $zone['size']);
          $this->writer->text($this->align($zone, $width), $y - $line_height * 0.3, $line, FALSE, $zone['size'], self::GREY);
        }
      }
    }
  }

  /**
   * Returns the left position of an element aligned in its zone.
   *
   * @param array{x: float, width: float, align: string} $zone
   *   The zone.
   * @param float $width
   *   The width of the element.
   */
  private function align(array $zone, float $width): float {
    return match ($zone['align']) {
      'center' => $zone['x'] + ($zone['width'] - $width) / 2,
      'right' => $zone['x'] + $zone['width'] - $width,
      default => $zone['x'],
    };
  }

  /**
   * Draws the background image of the current page.
   */
  private function drawBackground(): void {
    if ($this->background !== NULL) {
      $this->writer->image($this->background, 0, 0, $this->writer->width, $this->writer->height);
    }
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
   * @param string $align
   *   The alignment: left, center or right.
   */
  private function paragraph(string $text, bool $bold, float $size, array $color, string $align = 'left'): void {
    $line_height = $size * 1.35;
    $zone = ['x' => $this->left, 'width' => $this->contentWidth, 'align' => $align];
    foreach ($this->wrap(FontMetrics::encode(trim($text)), $bold, $size, $this->contentWidth) as $line) {
      $this->makeRoom($line_height);
      $this->y += $line_height;
      if ($line !== '') {
        $x = $this->align($zone, $this->width($line, $bold, $size));
        $this->writer->text($x, $this->y - $line_height * 0.25, $line, $bold, $size, $color);
      }
    }
  }

  /**
   * Draws the reference, in a framed box.
   *
   * @param string $reference
   *   The submission reference.
   * @param string $align
   *   The alignment of the texts in the box: left, center or right.
   */
  private function referenceBox(string $reference, string $align = 'left'): void {
    $label_size = $this->fontSize;
    $reference_size = $this->fontSize * 1.6;
    $padding = 4 * self::MM;
    $height = $padding * 2 + $label_size * 1.4 + $reference_size * 1.2;
    $this->makeRoom($height);
    $fill = array_map(static fn (int $value): int => (int) round($value + (255 - $value) * 0.88), $this->accent);
    $this->writer->rectangle($this->left, $this->y, $this->contentWidth, $height, [$fill[0], $fill[1], $fill[2]], $this->accent, 1);
    $zone = ['x' => $this->left + $padding, 'width' => $this->contentWidth - 2 * $padding, 'align' => $align];
    $label = FontMetrics::encode((string) $this->t('Your reference:'));
    $this->writer->text($this->align($zone, $this->width($label, FALSE, $label_size)), $this->y + $padding + $label_size, $label, FALSE, $label_size, self::GREY);
    $reference = FontMetrics::encode($reference);
    $this->writer->text($this->align($zone, $this->width($reference, TRUE, $reference_size)), $this->y + $padding + $label_size * 1.4 + $reference_size, $reference, TRUE, $reference_size, self::BLACK);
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
    $this->drawBackground();
    $this->y = $this->top;
  }

  /**
   * Draws the footer of the current page.
   */
  private function drawFooter(): void {
    if ($this->footer['height'] <= 0) {
      return;
    }
    $top = $this->writer->height - $this->left - $this->footer['height'];
    if ($this->footerLine) {
      $this->writer->line($this->left, $top - 4 * self::MM, $this->left + $this->contentWidth, $top - 4 * self::MM, $this->accent, 0.5);
    }
    $this->drawBand($this->footer, $top, TRUE);
  }

  /**
   * Returns the width of encoded text in the font of the receipt.
   */
  private function width(string $text, bool $bold, float $size): float {
    return FontMetrics::width($text, $bold, $size, $bold ? $this->boldFont : $this->regularFont);
  }

  /**
   * Splits encoded text into lines, in the font of the receipt.
   *
   * @return list<string>
   *   The lines.
   */
  private function wrap(string $text, bool $bold, float $size, float $max_width): array {
    return FontMetrics::wrap($text, $bold, $size, $max_width, $bold ? $this->boldFont : $this->regularFont);
  }

  /**
   * Loads an image of the settings, or returns NULL when it is unusable.
   */
  private function loadImage(mixed $file_id): ?PdfImage {
    $content = $this->fileContent($file_id);
    if ($content === NULL) {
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
   * Loads a font of the settings, or returns NULL when it is unusable.
   */
  private function loadFont(mixed $file_id): ?TrueTypeFont {
    $content = $this->fileContent($file_id);
    if ($content === NULL) {
      return NULL;
    }
    try {
      return TrueTypeFont::fromString($content);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
  }

  /**
   * Returns the content of a file of the settings, or NULL.
   */
  private function fileContent(mixed $file_id): ?string {
    if (!is_numeric($file_id) || (int) $file_id <= 0) {
      return NULL;
    }
    $file = $this->entityTypeManager->getStorage('file')->load((int) $file_id);
    if (!$file instanceof FileInterface) {
      return NULL;
    }
    $uri = $file->getFileUri();
    $content = is_string($uri) && is_file($uri) ? file_get_contents($uri) : FALSE;
    return is_string($content) ? $content : NULL;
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
