<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Unit\Pdf;

use Drupal\Tests\UnitTestCase;
use Drupal\webform_handoff\Pdf\FontMetrics;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the text metrics of the standard PDF fonts.
 */
#[CoversClass(FontMetrics::class)]
#[Group('webform_handoff')]
final class FontMetricsTest extends UnitTestCase {

  /**
   * Tests the conversion to the WinAnsi encoding.
   */
  public function testEncode(): void {
    self::assertSame("\xE9t\xE9 \x80 \x96", FontMetrics::encode('été € –'));
    // Characters outside the encoding become a question mark.
    self::assertSame('?', FontMetrics::encode('ł'));
  }

  /**
   * Tests the width of text.
   */
  public function testWidth(): void {
    // H 722, e 556, l 222, l 222, o 556 in Helvetica.
    self::assertEqualsWithDelta(22.78, FontMetrics::width('Hello', FALSE, 10), 0.001);
    // H 722, e 556, l 278, l 278, o 611 in Helvetica-Bold.
    self::assertEqualsWithDelta(24.45, FontMetrics::width('Hello', TRUE, 10), 0.001);
  }

  /**
   * Tests the wrapping of text.
   */
  public function testWrap(): void {
    $text = 'Because of a technical problem, your request could not be transmitted.';
    $lines = FontMetrics::wrap($text, FALSE, 10, 150);
    self::assertSame([
      'Because of a technical problem,',
      'your request could not be',
      'transmitted.',
    ], $lines);
    foreach ($lines as $line) {
      self::assertLessThanOrEqual(150, FontMetrics::width($line, FALSE, 10));
    }

    // Line breaks are kept, including empty lines.
    self::assertSame(['One', '', 'Two'], FontMetrics::wrap("One\n\nTwo", FALSE, 10, 150));

    // A word longer than the width is cut.
    $long = FontMetrics::wrap(str_repeat('W', 20), FALSE, 10, 50);
    self::assertGreaterThan(1, count($long));
    self::assertSame(str_repeat('W', 20), implode('', $long));
    foreach ($long as $line) {
      self::assertLessThanOrEqual(50, FontMetrics::width($line, FALSE, 10));
    }
  }

}
