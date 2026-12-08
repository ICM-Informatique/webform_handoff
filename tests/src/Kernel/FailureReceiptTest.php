<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\webform_handoff\Unit\Pdf\PdfFixtures;
use Drupal\file\Entity\File;
use Drupal\webform_handoff\FailureReceipt;
use Drupal\webform_handoff\Hook\HandoffHooks;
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
    self::assertStringContainsString('(Test pharmacy - WH-AAAA-BBBB - ', $pdf);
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
    $uri = 'public://logo.png';
    file_put_contents($uri, PdfFixtures::decode(PdfFixtures::PNG_RGB));
    $logo = File::create(['uri' => $uri, 'filename' => 'logo.png', 'status' => 1]);
    $logo->save();
    $this->config('webform_handoff.settings')
      ->set('pdf_page_size', 'letter')
      ->set('pdf_accent_color', '#FF0000')
      ->set('pdf_logo', (int) $logo->id())
      ->set('pdf_header', "[site]\nTest street 1")
      ->set('pdf_footer', 'Receipt [reference]')
      ->save();

    $pdf = $this->build();
    self::assertStringContainsString('/MediaBox [0 0 612 792]', $pdf);
    self::assertSame(1, substr_count($pdf, '/Subtype /Image'));
    self::assertStringContainsString('/Im1 Do', $pdf);
    self::assertStringContainsString('(Test street 1) Tj', $pdf);
    self::assertStringContainsString('(Receipt WH-AAAA-BBBB) Tj', $pdf);
    // The accent colour is used for the title.
    self::assertStringContainsString('1 0 0 rg', $pdf);

    // A logo that cannot be read is left out: the receipt is still built.
    file_put_contents($uri, 'not an image');
    $pdf = $this->build();
    self::assertStringNotContainsString('/Subtype /Image', $pdf);
    self::assertStringContainsString('(WH-AAAA-BBBB) Tj', $pdf);
  }

  /**
   * Tests that a long message continues on a second page, with the footer.
   */
  public function testPageBreak(): void {
    $this->config('webform_handoff.settings')
      ->set('failure_screen_message', str_repeat('A long message to fill the page. ', 400))
      ->set('pdf_footer', 'Footer line')
      ->save();
    $pdf = $this->build();
    self::assertSame(1, preg_match('/\/Type \/Pages \/Kids \[[^\]]*\] \/Count (\d+)/', $pdf, $matches));
    $pages = (int) ($matches[1] ?? 0);
    self::assertGreaterThan(1, $pages);
    // The footer is drawn once on every page.
    self::assertSame($pages, substr_count($pdf, '(Footer line) Tj'));
  }

  /**
   * Builds the receipt of a fictitious reference.
   */
  private function build(): string {
    return \Drupal::service('webform_handoff.failure_receipt')->build('WH-AAAA-BBBB', 1796737400);
  }

}
