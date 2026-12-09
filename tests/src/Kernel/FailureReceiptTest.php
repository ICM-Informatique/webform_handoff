<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\webform_handoff\Unit\Pdf\PdfFixtures;
use Drupal\file\Entity\File;
use Drupal\webform_handoff\FailureReceipt;
use Drupal\webform_handoff\Hook\HandoffHooks;
use Drupal\webform_handoff\Pdf\FontMetrics;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the PDF receipt of a submission that could not be transmitted.
 */
#[Group('webform_handoff')]
#[RunTestsInSeparateProcesses]
final class FailureReceiptTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    $this->installEntitySchema('user');
    $this->container->get('module_installer')->install(['webform_handoff']);
    $this->config('system.site')->set('name', 'Test pharmacy')->save();
    \Drupal::state()->set(HandoffHooks::STATE_CONTACT, "Phone 000 000 00 00\nOpen every day");
  }

  /**
   * Tests the content of the receipt with the default settings.
   */
  public function testDefaultReceipt(): void {
    $pdf = $this->build();

    self::assertStringStartsWith('%PDF-1.4', $pdf);
    self::assertStringContainsString('/MediaBox [0 0 595.28 841.89]', $pdf);
    // Default header and footer, with their placeholders replaced.
    self::assertStringContainsString('(Test pharmacy) Tj', $pdf);
    self::assertStringContainsString('(WH-AAAA-BBBB - ', $pdf);
    // A line below the header and a line above the footer.
    self::assertSame(2, substr_count($pdf, ' l S'));
    self::assertStringContainsString('(Your request could not be transmitted) Tj', $pdf);
    self::assertStringContainsString('(WH-AAAA-BBBB) Tj', $pdf);
    self::assertStringContainsString('(Date of the attempt: ', $pdf);
    self::assertStringContainsString('(Phone 000 000 00 00) Tj', $pdf);
    self::assertStringContainsString('(Open every day) Tj', $pdf);
    self::assertStringNotContainsString('/Subtype /Image', $pdf);
    self::assertSame('WH-AAAA-BBBB.pdf', FailureReceipt::fileName('WH-AAAA-BBBB'));
  }

  /**
   * Tests the settings of the receipt: page size, colour, logo, texts.
   */
  public function testSettings(): void {
    $logo = $this->createImage('logo.png');
    $emblem = $this->createImage('emblem.png');
    $this->config('webform_handoff.settings')
      ->set('pdf_page_size', 'letter')
      ->set('pdf_accent_color', '#FF0000')
      ->set('pdf_header_logo', (int) $logo->id())
      ->set('pdf_header_logo_position', 'center')
      ->set('pdf_header_left', '')
      ->set('pdf_header_center', "Test street 1\n1000 Test town")
      ->set('pdf_header_line', FALSE)
      ->set('pdf_footer_logo', (int) $emblem->id())
      ->set('pdf_footer_logo_position', 'center')
      ->set('pdf_footer_left', 'Receipt [reference]')
      ->set('pdf_footer_right', '[site]')
      ->set('pdf_footer_line', FALSE)
      ->save();

    $pdf = $this->build();
    self::assertStringContainsString('/MediaBox [0 0 612 792]', $pdf);
    self::assertSame(2, substr_count($pdf, '/Subtype /Image'));
    self::assertStringContainsString('(Receipt WH-AAAA-BBBB) Tj', $pdf);
    self::assertStringContainsString('(Test pharmacy) Tj', $pdf);
    // No separation line.
    self::assertSame(0, substr_count($pdf, ' l S'));
    // The accent colour is used for the title.
    self::assertStringContainsString('1 0 0 rg', $pdf);
    // The text of the centre zone is centred on the page.
    self::assertSame(1, preg_match('/ ([\d.]+) [\d.]+ Td \(Test street 1\) Tj/', $pdf, $matches));
    $width = FontMetrics::width('Test street 1', FALSE, 11 * 0.85);
    self::assertEqualsWithDelta(306, (float) $matches[1] + $width / 2, 0.1);

    // An image that cannot be read is left out: the receipt is still built.
    file_put_contents('public://logo.png', 'not an image');
    $pdf = $this->build();
    self::assertSame(1, substr_count($pdf, '/Subtype /Image'));
    self::assertStringContainsString('(WH-AAAA-BBBB) Tj', $pdf);
  }

  /**
   * Tests the background, drawn on every page, and the content limits.
   */
  public function testBackground(): void {
    $background = $this->createImage('background.png');
    $this->config('webform_handoff.settings')
      ->set('pdf_background', (int) $background->id())
      ->set('pdf_content_top', 60)
      ->set('pdf_content_bottom', 40)
      ->set('failure_screen_message', str_repeat('A long message to fill the page. ', 400))
      ->save();

    $pdf = $this->build();
    self::assertSame(1, preg_match('/\/Type \/Pages \/Kids \[[^\]]*\] \/Count (\d+)/', $pdf, $matches));
    $pages = (int) $matches[1];
    self::assertGreaterThan(1, $pages);
    // The background covers the whole page, on every page.
    self::assertSame($pages, substr_count($pdf, 'q 595.28 0 0 841.89 0 0 cm /Im1 Do Q'));
    // The title starts at the top of the content: 60 mm from the top.
    self::assertSame(1, preg_match('/ [\d.]+ ([\d.]+) Td \(Your request could not be transmitted\) Tj/', $pdf, $title));
    self::assertLessThan(841.89 - 60 * 72 / 25.4, (float) $title[1]);
    self::assertGreaterThan(841.89 - 75 * 72 / 25.4, (float) $title[1]);
  }

  /**
   * Tests the order, the visibility and the alignment of the body blocks.
   */
  public function testBlocks(): void {
    $this->config('webform_handoff.settings')
      ->set('failure_screen_message', 'Test message.')
      ->set('pdf_note', 'Keep this receipt with [reference].')
      ->set('pdf_blocks', [
        ['id' => 'message', 'enabled' => TRUE, 'align' => 'left'],
        ['id' => 'title', 'enabled' => TRUE, 'align' => 'center'],
        ['id' => 'reference', 'enabled' => TRUE, 'align' => 'right'],
        ['id' => 'date', 'enabled' => FALSE, 'align' => 'left'],
        ['id' => 'note', 'enabled' => TRUE, 'align' => 'left'],
      ])
      ->save();

    $pdf = $this->build();
    $message = strpos($pdf, '(Test message.) Tj');
    $title = strpos($pdf, '(Your request could not be transmitted) Tj');
    self::assertIsInt($message);
    self::assertIsInt($title);
    self::assertLessThan($title, $message);
    self::assertStringNotContainsString('(Date of the attempt: ', $pdf);
    self::assertStringContainsString('(Keep this receipt with WH-AAAA-BBBB.) Tj', $pdf);
    // A block missing from the settings is hidden.
    self::assertStringNotContainsString('(Contact) Tj', $pdf);
    // The centred title is centred on the page.
    self::assertSame(1, preg_match('/ ([\d.]+) [\d.]+ Td \(Your request could not be transmitted\) Tj/', $pdf, $matches));
    $width = FontMetrics::width('Your request could not be transmitted', TRUE, 11 * 1.6);
    self::assertEqualsWithDelta(595.28 / 2, (float) $matches[1] + $width / 2, 0.1);
    // The reference ends at the right edge of its box: 20 mm of margin and
    // 4 mm of padding from the edge of the page.
    self::assertSame(1, preg_match('/ ([\d.]+) [\d.]+ Td \(WH-AAAA-BBBB\) Tj/', $pdf, $matches));
    $width = FontMetrics::width('WH-AAAA-BBBB', TRUE, 11 * 1.6);
    self::assertEqualsWithDelta(595.28 - 24 * 72 / 25.4, (float) $matches[1] + $width, 0.1);

    // Without settings, every block but the note is shown.
    $this->config('webform_handoff.settings')->clear('pdf_blocks')->save();
    $pdf = $this->build();
    self::assertStringContainsString('(Date of the attempt: ', $pdf);
    self::assertStringContainsString('(Contact) Tj', $pdf);
    self::assertStringNotContainsString('(Keep this receipt', $pdf);
  }

  /**
   * Tests that a long message continues on a second page, with the footer.
   */
  public function testPageBreak(): void {
    $this->config('webform_handoff.settings')
      ->set('failure_screen_message', str_repeat('A long message to fill the page. ', 400))
      ->set('pdf_footer_left', 'Footer line')
      ->save();
    $pdf = $this->build();
    self::assertSame(1, preg_match('/\/Type \/Pages \/Kids \[[^\]]*\] \/Count (\d+)/', $pdf, $matches));
    $pages = (int) $matches[1];
    self::assertGreaterThan(1, $pages);
    // The footer is drawn once on every page.
    self::assertSame($pages, substr_count($pdf, '(Footer line) Tj'));
  }

  /**
   * Tests the embedded fonts.
   */
  public function testFonts(): void {
    $regular = $this->createImage('regular.ttf', PdfFixtures::decode(PdfFixtures::TTF));
    $bold = $this->createImage('bold.woff', PdfFixtures::decode(PdfFixtures::WOFF));
    $this->config('webform_handoff.settings')
      ->set('pdf_font_regular', (int) $regular->id())
      ->set('pdf_font_bold', (int) $bold->id())
      ->save();
    $pdf = $this->build();
    // Two fonts are embedded, and Helvetica is no longer used.
    self::assertSame(2, substr_count($pdf, '/FontFile2'));
    self::assertSame(2, substr_count($pdf, '/Subtype /TrueType /BaseFont /WebformHandoffTest-Regular'));
    self::assertStringNotContainsString('/BaseFont /Helvetica', $pdf);
    // The text is still written in the WinAnsi encoding.
    self::assertStringContainsString('(WH-AAAA-BBBB) Tj', $pdf);

    // Without a bold font, the regular font is embedded once for both.
    $this->config('webform_handoff.settings')->set('pdf_font_bold', 0)->save();
    $pdf = $this->build();
    self::assertSame(1, substr_count($pdf, '/FontFile2'));
    self::assertSame(2, substr_count($pdf, '/Subtype /TrueType'));

    // A bold font without a regular font is ignored.
    $this->config('webform_handoff.settings')
      ->set('pdf_font_regular', 0)
      ->set('pdf_font_bold', (int) $bold->id())
      ->save();
    $pdf = $this->build();
    self::assertStringNotContainsString('/FontFile2', $pdf);
    self::assertStringContainsString('/BaseFont /Helvetica-Bold', $pdf);

    // A font that cannot be read is replaced by Helvetica.
    file_put_contents('public://regular.ttf', 'not a font');
    $this->config('webform_handoff.settings')->set('pdf_font_regular', (int) $regular->id())->save();
    $pdf = $this->build();
    self::assertStringNotContainsString('/FontFile2', $pdf);
    self::assertStringContainsString('/BaseFont /Helvetica ', $pdf);
  }

  /**
   * Creates a permanent file, by default an image.
   */
  private function createImage(string $name, ?string $content = NULL): File {
    $uri = 'public://' . $name;
    file_put_contents($uri, $content ?? PdfFixtures::decode(PdfFixtures::PNG_RGB));
    $file = File::create(['uri' => $uri, 'filename' => $name, 'status' => 1]);
    $file->save();
    return $file;
  }

  /**
   * Builds the receipt of a fictitious reference.
   */
  private function build(): string {
    return \Drupal::service('webform_handoff.failure_receipt')->build('WH-AAAA-BBBB', 1796737400);
  }

}
