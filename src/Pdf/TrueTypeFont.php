<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Pdf;

/**
 * A TrueType font to embed in a PDF document.
 *
 * The font is read from a TrueType file (TTF) or from a WOFF file that holds
 * TrueType outlines. WOFF2 files, OpenType files with PostScript outlines
 * (CFF) and font collections are refused, as are fonts whose license does not
 * allow embedding. The widths are those of the characters 32 to 255 of the
 * WinAnsi (Windows-1252) encoding, used for the text of the document.
 */
final class TrueTypeFont {

  /**
   * The first character of the widths.
   */
  public const FIRST_CHAR = 32;

  /**
   * The last character of the widths.
   */
  public const LAST_CHAR = 255;

  /**
   * The largest font accepted, in bytes, once decompressed.
   */
  private const MAX_SIZE = 10485760;

  /**
   * The tables that a TrueType font needs.
   */
  private const REQUIRED_TABLES = ['cmap', 'glyf', 'head', 'hhea', 'hmtx', 'loca', 'maxp'];

  /**
   * Constructs a TrueTypeFont.
   *
   * @param string $data
   *   The font file, in the TrueType format.
   * @param string $name
   *   The PostScript name of the font.
   * @param list<int> $widths
   *   The widths of the characters 32 to 255, in thousandths of the font
   *   size.
   * @param array{0: int, 1: int, 2: int, 3: int} $boundingBox
   *   The bounding box of the glyphs, in thousandths of the font size.
   * @param int $ascent
   *   The ascent, in thousandths of the font size.
   * @param int $descent
   *   The descent, negative, in thousandths of the font size.
   * @param int $capHeight
   *   The height of the capital letters, in thousandths of the font size.
   * @param float $italicAngle
   *   The italic angle, in degrees.
   * @param bool $fixedPitch
   *   Whether all the glyphs have the same width.
   */
  private function __construct(
    public readonly string $data,
    public readonly string $name,
    public readonly array $widths,
    public readonly array $boundingBox,
    public readonly int $ascent,
    public readonly int $descent,
    public readonly int $capHeight,
    public readonly float $italicAngle,
    public readonly bool $fixedPitch,
  ) {}

  /**
   * Reads a font from the content of a TTF or WOFF file.
   *
   * @throws \InvalidArgumentException
   *   When the font is not supported or its license does not allow
   *   embedding.
   */
  public static function fromString(string $content): self {
    $signature = substr($content, 0, 4);
    if ($signature === 'wOF2') {
      throw new \InvalidArgumentException('WOFF2 fonts are not supported.');
    }
    if ($signature === 'wOFF') {
      $content = self::unwrapWoff($content);
    }
    $version = substr($content, 0, 4);
    if ($version === 'OTTO') {
      throw new \InvalidArgumentException('OpenType fonts with PostScript outlines are not supported.');
    }
    if ($version === 'ttcf') {
      throw new \InvalidArgumentException('Font collections are not supported.');
    }
    if ($version !== "\x00\x01\x00\x00" && $version !== 'true') {
      throw new \InvalidArgumentException('The file is not a TrueType font.');
    }
    if (strlen($content) > self::MAX_SIZE) {
      throw new \InvalidArgumentException('The font is too large.');
    }

    $tables = self::tables($content);
    foreach (self::REQUIRED_TABLES as $tag) {
      if (!isset($tables[$tag])) {
        throw new \InvalidArgumentException(sprintf('The font has no %s table.', $tag));
      }
    }

    // The embedding permissions: restricted license, or bitmaps only.
    $os2 = $tables['OS/2'] ?? NULL;
    $fs_type = $os2 === NULL ? 0 : self::u16($content, $os2[0] + 8);
    if (($fs_type & 0x000E) === 0x0002) {
      throw new \InvalidArgumentException('The license of the font does not allow embedding.');
    }
    if (($fs_type & 0x0200) !== 0) {
      throw new \InvalidArgumentException('The license of the font only allows embedding bitmaps.');
    }

    $head = $tables['head'][0];
    $units = self::u16($content, $head + 18);
    if ($units < 16 || $units > 16384) {
      throw new \InvalidArgumentException('The font has an invalid number of units per em.');
    }
    $scale = 1000 / $units;
    $bounding_box = [
      (int) round(self::s16($content, $head + 36) * $scale),
      (int) round(self::s16($content, $head + 38) * $scale),
      (int) round(self::s16($content, $head + 40) * $scale),
      (int) round(self::s16($content, $head + 42) * $scale),
    ];

    $hhea = $tables['hhea'][0];
    $ascent = (int) round(self::s16($content, $hhea + 4) * $scale);
    $descent = (int) round(self::s16($content, $hhea + 6) * $scale);
    $metrics = self::u16($content, $hhea + 34);
    [$hmtx, $hmtx_length] = $tables['hmtx'];
    if ($metrics === 0 || $metrics * 4 > $hmtx_length) {
      throw new \InvalidArgumentException('The font has invalid horizontal metrics.');
    }

    $cap_height = $ascent;
    if ($os2 !== NULL && $os2[1] >= 90 && self::u16($content, $os2[0]) >= 2) {
      $cap_height = (int) round(self::s16($content, $os2[0] + 88) * $scale);
    }
    $italic_angle = 0.0;
    $fixed_pitch = FALSE;
    $post = $tables['post'] ?? NULL;
    if ($post !== NULL && $post[1] >= 16) {
      $italic_angle = self::s32($content, $post[0] + 4) / 65536;
      $fixed_pitch = self::u32($content, $post[0] + 12) !== 0;
    }

    $lookup = self::characterMap($content, $tables['cmap'][0]);
    $widths = [];
    for ($code = self::FIRST_CHAR; $code <= self::LAST_CHAR; $code++) {
      $character = mb_ord(mb_convert_encoding(chr($code), 'UTF-8', 'Windows-1252'), 'UTF-8');
      $glyph = is_int($character) ? $lookup($character) : 0;
      $advance = self::u16($content, $hmtx + 4 * min($glyph, $metrics - 1));
      $widths[] = (int) round($advance * $scale);
    }

    return new self(
      $content,
      self::postScriptName($content, $tables['name'] ?? NULL),
      $widths,
      $bounding_box,
      $ascent,
      $descent,
      $cap_height,
      $italic_angle,
      $fixed_pitch,
    );
  }

  /**
   * Converts a WOFF file to a TrueType file.
   */
  private static function unwrapWoff(string $content): string {
    if (!function_exists('gzuncompress')) {
      throw new \InvalidArgumentException('WOFF fonts need the zlib extension of PHP.');
    }
    $flavor = substr($content, 4, 4);
    if ($flavor === 'OTTO') {
      throw new \InvalidArgumentException('OpenType fonts with PostScript outlines are not supported.');
    }
    $count = self::u16($content, 12);
    if ($count === 0 || self::u32($content, 16) > self::MAX_SIZE) {
      throw new \InvalidArgumentException('The WOFF file is invalid.');
    }

    $tables = [];
    $total = 0;
    for ($index = 0; $index < $count; $index++) {
      $entry = 44 + 20 * $index;
      $tag = self::bytes($content, $entry, 4);
      $offset = self::u32($content, $entry + 4);
      $compressed = self::u32($content, $entry + 8);
      $length = self::u32($content, $entry + 12);
      $total += $length;
      if ($compressed > $length || $total > self::MAX_SIZE) {
        throw new \InvalidArgumentException('The WOFF file is invalid.');
      }
      $data = self::bytes($content, $offset, $compressed);
      if ($compressed < $length) {
        $data = gzuncompress($data, $length);
        if (!is_string($data) || strlen($data) !== $length) {
          throw new \InvalidArgumentException('The WOFF file is invalid.');
        }
      }
      $tables[$tag] = ['data' => $data, 'checksum' => self::u32($content, $entry + 16)];
    }
    ksort($tables, SORT_STRING);

    $selector = (int) floor(log($count, 2));
    $range = (1 << $selector) * 16;
    $directory = $flavor . pack('nnnn', $count, $range, $selector, $count * 16 - $range);
    $body = '';
    $offset = 12 + 16 * $count;
    foreach ($tables as $tag => $table) {
      $length = strlen($table['data']);
      $padding = (4 - $length % 4) % 4;
      $directory .= $tag . pack('NNN', $table['checksum'], $offset, $length);
      $body .= $table['data'] . str_repeat("\0", $padding);
      $offset += $length + $padding;
    }
    return $directory . $body;
  }

  /**
   * Returns the tables of a TrueType font.
   *
   * @return array<string, array{0: int, 1: int}>
   *   The offset and the length of each table, keyed by tag.
   */
  private static function tables(string $content): array {
    $tables = [];
    $count = self::u16($content, 4);
    for ($index = 0; $index < $count; $index++) {
      $entry = 12 + 16 * $index;
      $offset = self::u32($content, $entry + 8);
      $length = self::u32($content, $entry + 12);
      if ($offset + $length > strlen($content)) {
        throw new \InvalidArgumentException('The font is truncated.');
      }
      $tables[self::bytes($content, $entry, 4)] = [$offset, $length];
    }
    return $tables;
  }

  /**
   * Returns the function that maps a Unicode character to its glyph.
   *
   * @return \Closure(int): int
   *   The function, which returns 0 for a character without glyph.
   */
  private static function characterMap(string $content, int $cmap): \Closure {
    $count = self::u16($content, $cmap + 2);
    $candidates = [];
    for ($index = 0; $index < $count; $index++) {
      $record = $cmap + 4 + 8 * $index;
      $platform = self::u16($content, $record);
      $encoding = self::u16($content, $record + 2);
      $table = $cmap + self::u32($content, $record + 4);
      $format = self::u16($content, $table);
      // Unicode subtables, the full repertoire first.
      $priority = match (TRUE) {
        $platform === 3 && $encoding === 10 && $format === 12 => 0,
        $platform === 0 && $format === 12 => 1,
        $platform === 3 && $encoding === 1 && $format === 4 => 2,
        $platform === 0 && $format === 4 => 3,
        default => NULL,
      };
      if ($priority !== NULL) {
        $candidates[$priority] = [$table, $format];
      }
    }
    if ($candidates === []) {
      throw new \InvalidArgumentException('The font has no Unicode character map.');
    }
    ksort($candidates);
    [$table, $format] = reset($candidates);

    if ($format === 12) {
      $groups = self::u32($content, $table + 12);
      return static function (int $character) use ($content, $table, $groups): int {
        for ($index = 0; $index < $groups; $index++) {
          $group = $table + 16 + 12 * $index;
          $start = self::u32($content, $group);
          if ($character >= $start && $character <= self::u32($content, $group + 4)) {
            return self::u32($content, $group + 8) + $character - $start;
          }
        }
        return 0;
      };
    }

    $segments = intdiv(self::u16($content, $table + 6), 2);
    return static function (int $character) use ($content, $table, $segments): int {
      $ends = $table + 14;
      $starts = $ends + 2 * $segments + 2;
      $deltas = $starts + 2 * $segments;
      $range_offsets = $deltas + 2 * $segments;
      for ($index = 0; $index < $segments; $index++) {
        if (self::u16($content, $ends + 2 * $index) < $character) {
          continue;
        }
        $start = self::u16($content, $starts + 2 * $index);
        if ($character < $start) {
          return 0;
        }
        $delta = self::u16($content, $deltas + 2 * $index);
        $range_offset = self::u16($content, $range_offsets + 2 * $index);
        if ($range_offset === 0) {
          return ($character + $delta) & 0xFFFF;
        }
        $glyph = self::u16($content, $range_offsets + 2 * $index + $range_offset + 2 * ($character - $start));
        return $glyph === 0 ? 0 : ($glyph + $delta) & 0xFFFF;
      }
      return 0;
    };
  }

  /**
   * Returns the PostScript name of the font, usable as a PDF name.
   *
   * @param string $content
   *   The font.
   * @param array{0: int, 1: int}|null $table
   *   The offset and length of the name table.
   */
  private static function postScriptName(string $content, ?array $table): string {
    $name = '';
    if ($table !== NULL) {
      $count = self::u16($content, $table[0] + 2);
      $strings = $table[0] + self::u16($content, $table[0] + 4);
      for ($index = 0; $index < $count && $name === ''; $index++) {
        $record = $table[0] + 6 + 12 * $index;
        $platform = self::u16($content, $record);
        if (self::u16($content, $record + 6) !== 6 || !in_array($platform, [1, 3], TRUE)) {
          continue;
        }
        $value = self::bytes($content, $strings + self::u16($content, $record + 10), self::u16($content, $record + 8));
        if ($platform === 3) {
          $value = mb_convert_encoding($value, 'UTF-8', 'UTF-16BE');
        }
        $name = substr((string) preg_replace('/[^A-Za-z0-9-]/', '', $value), 0, 63);
      }
    }
    return $name === '' ? 'EmbeddedFont' : $name;
  }

  /**
   * Returns bytes of the content.
   */
  private static function bytes(string $content, int $offset, int $length): string {
    if ($offset < 0 || $length < 0 || $offset + $length > strlen($content)) {
      throw new \InvalidArgumentException('The font is truncated.');
    }
    return substr($content, $offset, $length);
  }

  /**
   * Reads an unsigned 16-bit integer.
   */
  private static function u16(string $content, int $offset): int {
    $bytes = self::bytes($content, $offset, 2);
    return ord($bytes[0]) << 8 | ord($bytes[1]);
  }

  /**
   * Reads a signed 16-bit integer.
   */
  private static function s16(string $content, int $offset): int {
    $value = self::u16($content, $offset);
    return $value >= 0x8000 ? $value - 0x10000 : $value;
  }

  /**
   * Reads an unsigned 32-bit integer.
   */
  private static function u32(string $content, int $offset): int {
    return self::u16($content, $offset) << 16 | self::u16($content, $offset + 2);
  }

  /**
   * Reads a signed 32-bit integer.
   */
  private static function s32(string $content, int $offset): int {
    $value = self::u32($content, $offset);
    return $value >= 0x80000000 ? $value - 0x100000000 : $value;
  }

}
