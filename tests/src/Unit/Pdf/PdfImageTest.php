<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Unit\Pdf;

use Drupal\Tests\UnitTestCase;
use Drupal\webform_handoff\Pdf\PdfImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the reading of the images placed in the PDF receipt.
 */
#[CoversClass(PdfImage::class)]
#[Group('webform_handoff')]
final class PdfImageTest extends UnitTestCase {

  /**
   * Tests the supported images.
   */
  public function testSupportedImages(): void {
    $png = PdfImage::fromString((string) base64_decode(PdfFixtures::PNG_RGB));
    self::assertSame([4, 2, 'DeviceRGB', 'FlateDecode'], [$png->width, $png->height, $png->colorSpace, $png->filter]);
    self::assertStringContainsString('/Colors 3', $png->decodeParameters);
    self::assertStringContainsString('/Columns 4', $png->decodeParameters);

    $grey = PdfImage::fromString((string) base64_decode(PdfFixtures::PNG_GREY));
    self::assertSame([3, 3, 'DeviceGray'], [$grey->width, $grey->height, $grey->colorSpace]);

    $jpeg = PdfImage::fromString((string) base64_decode(PdfFixtures::JPEG));
    self::assertSame([5, 3, 'DeviceRGB', 'DCTDecode'], [$jpeg->width, $jpeg->height, $jpeg->colorSpace, $jpeg->filter]);
    self::assertSame('', $jpeg->decodeParameters);
  }

  /**
   * Tests that a PNG image with transparency is refused.
   */
  public function testTransparentPng(): void {
    $this->expectException(\InvalidArgumentException::class);
    PdfImage::fromString((string) base64_decode(PdfFixtures::PNG_RGBA));
  }

  /**
   * Tests that other content is refused.
   */
  public function testOtherContent(): void {
    $this->expectException(\InvalidArgumentException::class);
    PdfImage::fromString('<svg xmlns="http://www.w3.org/2000/svg"/>');
  }

  /**
   * Tests that a truncated image is refused.
   */
  public function testTruncatedImage(): void {
    $this->expectException(\InvalidArgumentException::class);
    PdfImage::fromString(substr((string) base64_decode(PdfFixtures::PNG_RGB), 0, 40));
  }

}
