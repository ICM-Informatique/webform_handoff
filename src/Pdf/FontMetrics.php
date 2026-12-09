<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Pdf;

/**
 * Text metrics of the fonts of the PDF documents.
 *
 * Without an embedded font, the widths, in thousandths of the font size, come
 * from the Adobe Font Metrics of the standard fonts Helvetica and
 * Helvetica-Bold, for the characters 32 to 255 of the WinAnsi
 * (Windows-1252) encoding. With an embedded font, they come from the font.
 */
final class FontMetrics {

  /**
   * Widths of Helvetica, characters 32 to 255.
   */
  private const REGULAR =
    '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 '
    . '556 556 556 556 556 556 556 556 556 556 278 278 584 584 584 556 '
    . '1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 '
    . '667 778 722 667 611 722 667 944 667 667 611 278 278 278 469 556 '
    . '333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 '
    . '556 556 333 500 278 556 500 722 500 500 500 334 260 334 584 278 '
    . '556 278 222 556 333 1000 556 556 333 1000 667 333 1000 278 611 278 '
    . '278 222 222 333 333 350 556 1000 333 1000 500 333 944 278 500 667 '
    . '278 333 556 556 556 556 260 556 333 737 370 556 584 333 737 333 '
    . '400 584 333 333 333 556 537 278 333 333 365 556 834 834 834 611 '
    . '667 667 667 667 667 667 1000 722 667 667 667 667 278 278 278 278 '
    . '722 722 778 778 778 778 778 584 778 722 722 722 722 667 667 611 '
    . '556 556 556 556 556 556 889 500 556 556 556 556 278 278 278 278 '
    . '556 556 556 556 556 556 556 584 611 556 556 556 556 500 556 500';

  /**
   * Widths of Helvetica-Bold, characters 32 to 255.
   */
  private const BOLD =
    '278 333 474 556 556 889 722 238 333 333 389 584 278 333 278 278 '
    . '556 556 556 556 556 556 556 556 556 556 333 333 584 584 584 611 '
    . '975 722 722 722 722 667 611 778 722 278 556 722 611 833 722 778 '
    . '667 778 722 667 611 722 667 944 667 667 611 333 278 333 584 556 '
    . '333 556 611 556 611 556 333 611 611 278 278 556 278 889 611 611 '
    . '611 611 389 556 333 611 556 778 556 556 500 389 280 389 584 278 '
    . '556 278 278 556 500 1000 556 556 333 1000 667 333 1000 278 611 278 '
    . '278 278 278 500 500 350 556 1000 333 1000 556 333 944 278 500 667 '
    . '278 333 556 556 556 556 280 556 333 737 370 556 584 333 737 333 '
    . '400 584 333 333 333 611 556 278 333 333 365 556 834 834 834 611 '
    . '722 722 722 722 722 722 1000 722 667 667 667 667 278 278 278 278 '
    . '722 722 778 778 778 778 778 584 778 722 722 722 722 667 667 611 '
    . '556 556 556 556 556 556 889 556 556 556 556 556 278 278 278 278 '
    . '611 611 611 611 611 611 611 584 611 611 611 611 611 556 611 556';

  /**
   * The parsed widths, keyed by font then by character code.
   *
   * @var array<string, list<int>>
   */
  private static array $widths = [];

  /**
   * Converts UTF-8 text to the WinAnsi encoding of the standard fonts.
   *
   * Characters that the encoding cannot represent become a question mark.
   */
  public static function encode(string $text): string {
    return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
  }

  /**
   * Returns the width of encoded text, in points.
   *
   * @param string $text
   *   Text in the WinAnsi encoding.
   * @param bool $bold
   *   Whether the text is bold.
   * @param float $size
   *   The font size, in points.
   * @param \Drupal\webform_handoff\Pdf\TrueTypeFont|null $font
   *   The embedded font, or NULL for the standard font.
   */
  public static function width(string $text, bool $bold, float $size, ?TrueTypeFont $font = NULL): float {
    $widths = $font === NULL ? self::widths($bold) : $font->widths;
    $total = 0;
    foreach (str_split($text) as $byte) {
      $code = ord($byte);
      $total += $code >= 32 ? $widths[$code - 32] : 0;
    }
    return $total * $size / 1000;
  }

  /**
   * Splits encoded text into lines that fit a width.
   *
   * Line breaks in the text are kept. A word longer than the width is cut.
   *
   * @param string $text
   *   Text in the WinAnsi encoding.
   * @param bool $bold
   *   Whether the text is bold.
   * @param float $size
   *   The font size, in points.
   * @param float $max_width
   *   The available width, in points.
   * @param \Drupal\webform_handoff\Pdf\TrueTypeFont|null $font
   *   The embedded font, or NULL for the standard font.
   *
   * @return list<string>
   *   The lines.
   */
  public static function wrap(string $text, bool $bold, float $size, float $max_width, ?TrueTypeFont $font = NULL): array {
    $lines = [];
    $paragraphs = preg_split('/\r\n|\r|\n/', $text);
    foreach ($paragraphs === FALSE ? [] : $paragraphs as $paragraph) {
      $line = '';
      foreach (explode(' ', $paragraph) as $word) {
        $candidate = $line === '' ? $word : $line . ' ' . $word;
        if (self::width($candidate, $bold, $size, $font) <= $max_width) {
          $line = $candidate;
          continue;
        }
        if ($line !== '') {
          $lines[] = $line;
        }
        $line = '';
        // Cut a word that does not fit on a line of its own.
        while ($word !== '' && self::width($word, $bold, $size, $font) > $max_width) {
          $length = strlen($word) - 1;
          while ($length > 1 && self::width(substr($word, 0, $length), $bold, $size, $font) > $max_width) {
            $length--;
          }
          $lines[] = substr($word, 0, $length);
          $word = substr($word, $length);
        }
        $line = $word;
      }
      $lines[] = $line;
    }
    return $lines;
  }

  /**
   * Returns the widths of a font.
   *
   * @return list<int>
   *   The widths of the characters 32 to 255.
   */
  private static function widths(bool $bold): array {
    $key = $bold ? 'bold' : 'regular';
    if (!isset(self::$widths[$key])) {
      self::$widths[$key] = array_map('intval', explode(' ', $bold ? self::BOLD : self::REGULAR));
    }
    return self::$widths[$key];
  }

}
