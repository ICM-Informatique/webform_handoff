<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Unit\Pdf;

use Drupal\Tests\UnitTestCase;
use Drupal\webform_handoff\Pdf\FontMetrics;
use Drupal\webform_handoff\Pdf\TrueTypeFont;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the reading of TrueType fonts.
 */
#[CoversClass(TrueTypeFont::class)]
#[Group('webform_handoff')]
final class TrueTypeFontTest extends UnitTestCase {

  /**
   * Tests a TrueType font and the same font in a WOFF file.
   */
  public function testFont(): void {
    $font = TrueTypeFont::fromString(PdfFixtures::decode(PdfFixtures::TTF));
    self::assertSame('WebformHandoffTest-Regular', $font->name);
    self::assertSame(PdfFixtures::decode(PdfFixtures::TTF), $font->data);
    self::assertCount(224, $font->widths);
    // Advance widths in units of 2048 per em, converted to thousandths:
    // space 512, A 1434, B 1229, a 1024, and 1024 for the missing glyphs.
    self::assertSame(250, $font->widths[ord(' ') - 32]);
    self::assertSame(700, $font->widths[ord('A') - 32]);
    self::assertSame(600, $font->widths[ord('B') - 32]);
    self::assertSame(500, $font->widths[ord('a') - 32]);
    self::assertSame(500, $font->widths[0xE9 - 32]);
    // Bounding box 100 0 1334 1400, ascent 1638, descent -410.
    self::assertSame([49, 0, 651, 684], $font->boundingBox);
    self::assertSame(800, $font->ascent);
    self::assertSame(-200, $font->descent);
    self::assertSame(684, $font->capHeight);
    self::assertSame(0.0, $font->italicAngle);
    self::assertFalse($font->fixedPitch);

    // A space, an A and a B, at 10 points.
    self::assertEqualsWithDelta(15.5, FontMetrics::width(' AB', FALSE, 10, $font), 0.001);

    $woff = TrueTypeFont::fromString(PdfFixtures::decode(PdfFixtures::WOFF));
    self::assertSame($font->name, $woff->name);
    self::assertSame($font->widths, $woff->widths);
    self::assertSame($font->boundingBox, $woff->boundingBox);
    self::assertStringStartsWith("\x00\x01\x00\x00", $woff->data);
    // The converted font can be read again.
    self::assertSame($font->widths, TrueTypeFont::fromString($woff->data)->widths);
  }

  /**
   * Tests the embedding permissions of the font.
   */
  public function testPermissions(): void {
    // Preview and print, and editable embedding, are accepted.
    self::assertSame(700, TrueTypeFont::fromString(PdfFixtures::fontWithPermissions(0x0004))->widths[33]);
    self::assertSame(700, TrueTypeFont::fromString(PdfFixtures::fontWithPermissions(0x0008))->widths[33]);

    foreach ([0x0002, 0x0200] as $fs_type) {
      try {
        TrueTypeFont::fromString(PdfFixtures::fontWithPermissions($fs_type));
        self::fail(sprintf('The font with the permissions %04X is refused.', $fs_type));
      }
      catch (\InvalidArgumentException $exception) {
        self::assertStringContainsString('license', $exception->getMessage());
      }
    }
  }

  /**
   * Tests that unsupported files are refused.
   */
  #[DataProvider('providerUnsupported')]
  public function testUnsupported(string $content, string $message): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($message);
    TrueTypeFont::fromString($content);
  }

  /**
   * Provides unsupported files.
   *
   * @return array<string, array{0: string, 1: string}>
   *   The content and the expected message.
   */
  public static function providerUnsupported(): array {
    $font = PdfFixtures::decode(PdfFixtures::TTF);
    return [
      'WOFF2' => ['wOF2' . str_repeat("\0", 60), 'WOFF2 fonts are not supported.'],
      'CFF outlines' => ['OTTO' . substr($font, 4), 'OpenType fonts with PostScript outlines are not supported.'],
      'collection' => ['ttcf' . str_repeat("\0", 60), 'Font collections are not supported.'],
      'other file' => ['%PDF-1.4', 'The file is not a TrueType font.'],
      'truncated font' => [substr($font, 0, 100), 'The font is truncated.'],
    ];
  }

}
