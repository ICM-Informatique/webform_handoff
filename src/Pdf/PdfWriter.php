<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Pdf;

/**
 * Writes a simple PDF document: text, lines, rectangles and images.
 *
 * The document uses the standard fonts Helvetica and Helvetica-Bold, which
 * every PDF reader provides, or embedded TrueType fonts. Positions are given
 * in points from the top left corner of the page.
 */
final class PdfWriter {

  /**
   * The content of the finished pages.
   *
   * @var list<string>
   */
  private array $pages = [];

  /**
   * The content of the current page.
   */
  private string $currentPage = '';

  /**
   * The images, keyed by their resource name.
   *
   * @var array<string, \Drupal\webform_handoff\Pdf\PdfImage>
   */
  private array $images = [];

  /**
   * The embedded fonts of the regular and the bold text.
   *
   * @var array{0: ?\Drupal\webform_handoff\Pdf\TrueTypeFont, 1: ?\Drupal\webform_handoff\Pdf\TrueTypeFont}
   */
  private array $fonts = [NULL, NULL];

  /**
   * Constructs a PdfWriter.
   *
   * @param float $width
   *   The page width, in points.
   * @param float $height
   *   The page height, in points.
   */
  public function __construct(
    public readonly float $width,
    public readonly float $height,
  ) {}

  /**
   * Sets the embedded fonts.
   *
   * @param \Drupal\webform_handoff\Pdf\TrueTypeFont|null $regular
   *   The font of the regular text, or NULL for Helvetica.
   * @param \Drupal\webform_handoff\Pdf\TrueTypeFont|null $bold
   *   The font of the bold text, or NULL for Helvetica-Bold. It can be the
   *   font of the regular text: the font is then embedded once.
   */
  public function setFonts(?TrueTypeFont $regular, ?TrueTypeFont $bold): void {
    $this->fonts = [$regular, $bold];
  }

  /**
   * Starts a new page.
   */
  public function addPage(): void {
    $this->pages[] = $this->currentPage;
    $this->currentPage = '';
  }

  /**
   * Writes a line of text.
   *
   * @param float $x
   *   The left position of the text.
   * @param float $y
   *   The position of the baseline, from the top of the page.
   * @param string $text
   *   The text, in the WinAnsi encoding (see FontMetrics::encode()).
   * @param bool $bold
   *   Whether the text is bold.
   * @param float $size
   *   The font size, in points.
   * @param array{0: int, 1: int, 2: int} $color
   *   The colour, as red, green and blue from 0 to 255.
   */
  public function text(float $x, float $y, string $text, bool $bold, float $size, array $color): void {
    $this->append(sprintf(
      "BT /%s %s Tf %s rg %s %s Td (%s) Tj ET\n",
      $bold ? 'F2' : 'F1',
      self::number($size),
      self::color($color),
      self::number($x),
      self::number($this->height - $y),
      strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => '']),
    ));
  }

  /**
   * Draws a straight line.
   *
   * @param float $x1
   *   The start, from the left.
   * @param float $y1
   *   The start, from the top.
   * @param float $x2
   *   The end, from the left.
   * @param float $y2
   *   The end, from the top.
   * @param array{0: int, 1: int, 2: int} $color
   *   The colour.
   * @param float $line_width
   *   The line width, in points.
   */
  public function line(float $x1, float $y1, float $x2, float $y2, array $color, float $line_width): void {
    $this->append(sprintf(
      "%s RG %s w %s %s m %s %s l S\n",
      self::color($color),
      self::number($line_width),
      self::number($x1),
      self::number($this->height - $y1),
      self::number($x2),
      self::number($this->height - $y2),
    ));
  }

  /**
   * Draws a rectangle.
   *
   * @param float $x
   *   The left side.
   * @param float $y
   *   The top side, from the top of the page.
   * @param float $width
   *   The width.
   * @param float $height
   *   The height.
   * @param array{0: int, 1: int, 2: int}|null $fill
   *   The fill colour, or NULL for none.
   * @param array{0: int, 1: int, 2: int}|null $stroke
   *   The border colour, or NULL for none.
   * @param float $line_width
   *   The border width, in points.
   */
  public function rectangle(float $x, float $y, float $width, float $height, ?array $fill, ?array $stroke, float $line_width = 1.0): void {
    if ($fill === NULL && $stroke === NULL) {
      return;
    }
    $operations = '';
    if ($fill !== NULL) {
      $operations .= self::color($fill) . ' rg ';
    }
    if ($stroke !== NULL) {
      $operations .= self::color($stroke) . ' RG ' . self::number($line_width) . ' w ';
    }
    $operator = match (TRUE) {
      $fill !== NULL && $stroke !== NULL => 'B',
      $fill !== NULL => 'f',
      default => 'S',
    };
    $this->append(sprintf(
      "%s%s %s %s %s re %s\n",
      $operations,
      self::number($x),
      self::number($this->height - $y - $height),
      self::number($width),
      self::number($height),
      $operator,
    ));
  }

  /**
   * Places an image.
   *
   * @param \Drupal\webform_handoff\Pdf\PdfImage $image
   *   The image.
   * @param float $x
   *   The left side.
   * @param float $y
   *   The top side, from the top of the page.
   * @param float $width
   *   The displayed width.
   * @param float $height
   *   The displayed height.
   */
  public function image(PdfImage $image, float $x, float $y, float $width, float $height): void {
    $name = array_search($image, $this->images, TRUE);
    if ($name === FALSE) {
      $name = 'Im' . (count($this->images) + 1);
      $this->images[$name] = $image;
    }
    $this->append(sprintf(
      "q %s 0 0 %s %s %s cm /%s Do Q\n",
      self::number($width),
      self::number($height),
      self::number($x),
      self::number($this->height - $y - $height),
      $name,
    ));
  }

  /**
   * Returns the PDF document.
   *
   * @param string $title
   *   The document title, in UTF-8.
   * @param int $timestamp
   *   The creation date.
   */
  public function output(string $title, int $timestamp): string {
    // Object numbers: 1 catalog, 2 page tree, 3 and 4 fonts, then images,
    // then the embedded fonts, then a page and its content for each page,
    // then the information.
    $objects = [];
    $number = 5;
    $image_references = '';
    foreach ($this->images as $name => $image) {
      $dictionary = sprintf(
        '<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /%s /BitsPerComponent 8 /Filter /%s%s /Length %d >>',
        $image->width,
        $image->height,
        $image->colorSpace,
        $image->filter,
        $image->decodeParameters === '' ? '' : ' /DecodeParms ' . $image->decodeParameters,
        strlen($image->data),
      );
      $objects[$number] = $dictionary . "\nstream\n" . $image->data . "\nendstream";
      $image_references .= sprintf(' /%s %d 0 R', $name, $number);
      $number++;
    }
    $descriptors = [];
    foreach ([3 => 'Helvetica', 4 => 'Helvetica-Bold'] as $id => $standard) {
      $font = $this->fonts[$id - 3];
      if ($font === NULL) {
        $objects[$id] = '<< /Type /Font /Subtype /Type1 /BaseFont /' . $standard . ' /Encoding /WinAnsiEncoding >>';
        continue;
      }
      $key = spl_object_id($font);
      if (!isset($descriptors[$key])) {
        $descriptors[$key] = $number;
        $objects[$number] = self::fontDescriptor($font, $number + 1);
        $objects[$number + 1] = self::fontFile($font);
        $number += 2;
      }
      $objects[$id] = sprintf(
        '<< /Type /Font /Subtype /TrueType /BaseFont /%s /FirstChar %d /LastChar %d /Widths [%s] /Encoding /WinAnsiEncoding /FontDescriptor %d 0 R >>',
        $font->name,
        TrueTypeFont::FIRST_CHAR,
        TrueTypeFont::LAST_CHAR,
        implode(' ', $font->widths),
        $descriptors[$key],
      );
    }
    $resources = '<< /Font << /F1 3 0 R /F2 4 0 R >>' . ($image_references === '' ? '' : ' /XObject <<' . $image_references . ' >>') . ' >>';
    $kids = [];
    foreach ([...$this->pages, $this->currentPage] as $content) {
      $kids[] = $number . ' 0 R';
      $objects[$number] = sprintf(
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources %s /Contents %d 0 R >>',
        self::number($this->width),
        self::number($this->height),
        $resources,
        $number + 1,
      );
      $objects[$number + 1] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($content), $content);
      $number += 2;
    }
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', $kids), count($kids));
    $info = $number;
    $objects[$info] = sprintf(
      '<< /Title %s /Producer (Webform Handoff) /CreationDate (D:%s) >>',
      self::textString($title),
      gmdate('YmdHis', $timestamp) . 'Z',
    );
    ksort($objects);

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    foreach ($objects as $id => $object) {
      $offsets[$id] = strlen($pdf);
      $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= 'xref' . "\n0 " . ($info + 1) . "\n0000000000 65535 f \n";
    for ($id = 1; $id <= $info; $id++) {
      $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
    }
    $pdf .= sprintf("trailer\n<< /Size %d /Root 1 0 R /Info %d 0 R >>\nstartxref\n%d\n%%%%EOF\n", $info + 1, $info, $xref);
    return $pdf;
  }

  /**
   * Returns the descriptor of an embedded font.
   *
   * @param \Drupal\webform_handoff\Pdf\TrueTypeFont $font
   *   The font.
   * @param int $file
   *   The object number of the font file.
   */
  private static function fontDescriptor(TrueTypeFont $font, int $file): string {
    // Flags: non-symbolic, plus fixed pitch and italic when they apply.
    $flags = 32 | ($font->fixedPitch ? 1 : 0) | ($font->italicAngle !== 0.0 ? 64 : 0);
    return sprintf(
      '<< /Type /FontDescriptor /FontName /%s /Flags %d /FontBBox [%s] /ItalicAngle %s /Ascent %d /Descent %d /CapHeight %d /StemV 80 /FontFile2 %d 0 R >>',
      $font->name,
      $flags,
      implode(' ', $font->boundingBox),
      self::number($font->italicAngle),
      $font->ascent,
      $font->descent,
      $font->capHeight,
      $file,
    );
  }

  /**
   * Returns the stream of an embedded font file, compressed when possible.
   */
  private static function fontFile(TrueTypeFont $font): string {
    $data = $font->data;
    $filter = '';
    if (function_exists('gzcompress')) {
      $compressed = gzcompress($data);
      if (is_string($compressed)) {
        $data = $compressed;
        $filter = ' /Filter /FlateDecode';
      }
    }
    return sprintf("<< /Length %d /Length1 %d%s >>\nstream\n%s\nendstream", strlen($data), strlen($font->data), $filter, $data);
  }

  /**
   * Adds operations to the current page.
   */
  private function append(string $operations): void {
    $this->currentPage .= $operations;
  }

  /**
   * Formats a number for the PDF.
   */
  private static function number(float $value): string {
    $formatted = rtrim(rtrim(sprintf('%.2F', $value), '0'), '.');
    return $formatted === '-0' || $formatted === '' ? '0' : $formatted;
  }

  /**
   * Formats a colour for the PDF.
   *
   * @param array{0: int, 1: int, 2: int} $color
   *   The colour, as red, green and blue from 0 to 255.
   */
  private static function color(array $color): string {
    return implode(' ', array_map(static fn (int $value): string => self::number(max(0, min(255, $value)) / 255), $color));
  }

  /**
   * Encodes a text string of the document information in UTF-16.
   */
  private static function textString(string $text): string {
    return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'))) . '>';
  }

}
