<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Unit\Pdf;

/**
 * Small images used by the tests, encoded in base64.
 */
final class PdfFixtures {

  /**
   * A 4 x 2 colour PNG image.
   */
  public const PNG_RGB =
    'iVBORw0KGgoAAAANSUhEUgAAAAQAAAACCAIAAADwyuo0AAAAFElEQVR4XmPk'
    . 'qghggAEmOIuBgQEAE7gA1iYhpw0AAAAASUVORK5CYII=';

  /**
   * A 3 x 3 grey PNG image.
   */
  public const PNG_GREY =
    'iVBORw0KGgoAAAANSUhEUgAAAAMAAAADCAAAAABzQ+pjAAAAD0lEQVR4XmNs'
    . 'YGBgYoBgAAWwAIa87VMyAAAAAElFTkSuQmCC';

  /**
   * A 2 x 2 PNG image with transparency.
   */
  public const PNG_RGBA =
    'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAYAAABytg0kAAAAC0lEQVR4XmNg'
    . 'QAcAABIAAQu7JJwAAAAASUVORK5CYII=';

  /**
   * A 5 x 3 colour JPEG image.
   */
  public const JPEG =
    '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDABALDA4MChAODQ4SERATGCgaGBYW'
    . 'GDEjJR0oOjM9PDkzODdASFxOQERXRTc4UG1RV19iZ2hnPk1xeXBkeFxlZ2P/'
    . '2wBDARESEhgVGC8aGi9jQjhCY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2Nj'
    . 'Y2NjY2NjY2NjY2NjY2NjY2NjY2NjY2P/wAARCAADAAUDASIAAhEBAxEB/8QA'
    . 'HwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUF'
    . 'BAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkK'
    . 'FhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1'
    . 'dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXG'
    . 'x8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEB'
    . 'AQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAEC'
    . 'AxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRom'
    . 'JygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOE'
    . 'hYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU'
    . '1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDAooorgPrT'
    . '/9k=';

  /**
   * Decodes a fixture.
   */
  public static function decode(string $data): string {
    $decoded = base64_decode($data, TRUE);
    if ($decoded === FALSE) {
      throw new \LogicException('Invalid fixture.');
    }
    return $decoded;
  }

}
