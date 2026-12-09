<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Unit\Pdf;

use Drupal\Tests\UnitTestCase;
use Drupal\webform_handoff\Pdf\FontMetrics;
use Drupal\webform_handoff\Pdf\PdfImage;
use Drupal\webform_handoff\Pdf\PdfWriter;
use Drupal\webform_handoff\Pdf\TrueTypeFont;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the PDF writer.
 */
#[CoversClass(PdfWriter::class)]
#[Group('webform_handoff')]
final class PdfWriterTest extends UnitTestCase {

  /**
   * Tests the structure and the content of a document.
   */
  public function testDocument(): void {
    $writer = new PdfWriter(595.28, 841.89);
    $writer->text(56, 80, FontMetrics::encode('Reference (test) été'), TRUE, 14, [0, 0, 0]);
    $writer->line(56, 90, 539, 90, [31, 92, 153], 1);
    $writer->rectangle(56, 100, 200, 40, [230, 240, 250], [31, 92, 153]);
    $image = PdfImage::fromString(PdfFixtures::decode(PdfFixtures::PNG_RGB));
    $writer->image($image, 56, 150, 40, 20);
    $writer->image($image, 120, 150, 40, 20);
    $writer->addPage();
    $writer->text(56, 80, 'Page 2', FALSE, 10, [0, 0, 0]);
    $pdf = $writer->output('Référence', 1796737400);

    self::assertStringStartsWith("%PDF-1.4\n", $pdf);
    self::assertStringEndsWith("%%EOF\n", $pdf);
    // Text is written in the WinAnsi encoding, with parentheses escaped.
    self::assertStringContainsString("(Reference \\(test\\) \xE9t\xE9) Tj", $pdf);
    self::assertStringContainsString('/BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding', $pdf);
    self::assertStringContainsString('/MediaBox [0 0 595.28 841.89]', $pdf);
    self::assertStringContainsString('/Count 2', $pdf);
    // The same image is stored once.
    self::assertSame(1, substr_count($pdf, '/Subtype /Image'));
    self::assertSame(2, substr_count($pdf, '/Im1 Do'));
    // The title is written in UTF-16.
    self::assertStringContainsString('/Title <FEFF005200E90066', $pdf);
    self::assertStringContainsString('/CreationDate (D:20261208134320Z)', $pdf);

    // Every entry of the cross-reference table points to its object.
    self::assertSame(1, preg_match('/startxref\n(\d+)\n/', $pdf, $start));
    $xref = (int) $start[1];
    self::assertSame('xref', substr($pdf, $xref, 4));
    self::assertSame(1, preg_match('/^xref\n0 (\d+)\n/', substr($pdf, $xref), $count));
    $entries = (int) $count[1];
    $table = substr($pdf, $xref + strlen("xref\n0 " . $entries . "\n"), 20 * $entries);
    for ($id = 1; $id < $entries; $id++) {
      $offset = (int) substr($table, 20 * $id, 10);
      self::assertSame($id . ' 0 obj', substr($pdf, $offset, strlen($id . ' 0 obj')));
    }
  }

  /**
   * Tests the embedding of TrueType fonts.
   */
  public function testEmbeddedFonts(): void {
    $font = TrueTypeFont::fromString(PdfFixtures::decode(PdfFixtures::TTF));
    $writer = new PdfWriter(595.28, 841.89);
    // The same font for the regular and the bold text is embedded once.
    $writer->setFonts($font, $font);
    $writer->text(56, 80, 'AB', FALSE, 12, [0, 0, 0]);
    $writer->text(56, 100, 'Ba', TRUE, 12, [0, 0, 0]);
    $pdf = $writer->output('Fonts', 1796737400);

    self::assertSame(2, substr_count($pdf, '/Subtype /TrueType /BaseFont /WebformHandoffTest-Regular'));
    self::assertStringNotContainsString('/BaseFont /Helvetica', $pdf);
    self::assertSame(1, substr_count($pdf, '/FontFile2'));
    self::assertStringContainsString('/FirstChar 32 /LastChar 255 /Widths [250 ', $pdf);
    self::assertStringContainsString('/FontBBox [49 0 651 684] /ItalicAngle 0 /Ascent 800 /Descent -200 /CapHeight 684', $pdf);
    self::assertSame(1, preg_match('/\/Length (\d+) \/Length1 (\d+) \/Filter \/FlateDecode >>\nstream\n/', $pdf, $matches, PREG_OFFSET_CAPTURE));
    self::assertSame(strlen($font->data), (int) $matches[2][0]);
    // The stream holds the compressed font.
    $stream = substr($pdf, $matches[0][1] + strlen($matches[0][0]), (int) $matches[1][0]);
    self::assertSame($font->data, gzuncompress($stream));

    // Without a bold font, the bold text uses Helvetica-Bold.
    $writer = new PdfWriter(595.28, 841.89);
    $writer->setFonts($font, NULL);
    $pdf = $writer->output('Fonts', 1796737400);
    self::assertSame(1, substr_count($pdf, '/Subtype /TrueType'));
    self::assertStringContainsString('/BaseFont /Helvetica-Bold', $pdf);
  }

}
