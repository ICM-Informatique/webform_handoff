<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Unit\Pdf;

/**
 * Small images and fonts used by the tests, encoded in base64.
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
   * A TrueType font with the space, A, B and a, with 2048 units per em.
   */
  public const TTF =
    'AAEAAAAKAIAAAwAgT1MvMk6MSIYAAAEoAAAAYGNtYXAAVwDrAAABnAAAAERn'
    . 'bHlmw9+QDgAAAewAAABoaGVhZDMtmhIAAACsAAAANmhoZWEMAgRqAAAA5AAA'
    . 'ACRobXR4FGcBkAAAAYgAAAAUbG9jYQA0AFsAAAHgAAAADG1heHAABwAGAAAB'
    . 'CAAAACBuYW1l61dDvgAAAlQAAADtcG9zdAAvAGgAAANEAAAALAABAAAAAQAA'
    . 'AWMeAF8PPPUAAwgAAAAAAOc+p9EAAAAA5z6n0QBkAAAFNgV4AAAAAwACAAAA'
    . 'AAAAAAEAAAZm/mYAAAWaAGQAZAU2AAEAAAAAAAAAAAAAAAAAAAAFAAEAAAAF'
    . 'AAQAAQAAAAAAAgAAAAAAAAAAAAAAAAAAAAAAAwQVAZAABQAAAAAAAAAAAAAA'
    . 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABAAAAAAAAAAAAAAAAPz8/PwAA'
    . 'ACAAYQZm/mYAAAZmAZoAAAAAAAAAAAAABXgAAAAgAAAEAABkAgAAAAWaAGQE'
    . 'zQBkBAAAZAAAAAIAAAADAAAAFAADAAEAAAAUAAQAMAAAAAgACAACAAAAIABC'
    . 'AGH//wAAACAAQQBh////4f/B/6MAAQAAAAAAAAAAAAAADQANABoAJwA0AAEA'
    . 'ZAAAA5wFeAADAAAzESERZAM4BXj6iAAAAQBkAAAFNgV4AAMAADMRIRFkBNIF'
    . 'ePqIAAABAGQAAARpBXgAAwAAMxEhEWQEBQV4+ogAAAEAZAAAA5wFeAADAAAz'
    . 'ESERZAM4BXj6iAAAAAAGAE4AAQAAAAAAAQAUAAAAAQAAAAAAAgAHABQAAQAA'
    . 'AAAABgAaABsAAwABBAkAAQAoADUAAwABBAkAAgAOAF0AAwABBAkABgA0AGtX'
    . 'ZWJmb3JtIEhhbmRvZmYgVGVzdFJlZ3VsYXJXZWJmb3JtSGFuZG9mZlRlc3Qt'
    . 'UmVndWxhcgBXAGUAYgBmAG8AcgBtACAASABhAG4AZABvAGYAZgAgAFQAZQBz'
    . 'AHQAUgBlAGcAdQBsAGEAcgBXAGUAYgBmAG8AcgBtAEgAYQBuAGQAbwBmAGYA'
    . 'VABlAHMAdAAtAFIAZQBnAHUAbABhAHIAAAAAAgAAAAAAAAAAAAAAAAAAAAAA'
    . 'AAAAAAAAAAAAAAAAAAAFAAAAAwAkACUARA==';

  /**
   * The same font in a WOFF file.
   */
  public const WOFF =
    'd09GRgABAAAAAALMAAoAAAAAA3AAAQAAAAAAAAAAAAAAAAAAAAAAAAAAAABP'
    . 'Uy8yAAABZAAAADEAAABgToxIhmNtYXAAAAGsAAAAOgAAAEQAVwDrZ2x5ZgAA'
    . 'AfQAAAA2AAAAaMPfkA5oZWFkAAAA9AAAADYAAAA2My2aEmhoZWEAAAEsAAAA'
    . 'IAAAACQMAgRqaG10eAAAAZgAAAAUAAAAFBRnAZBsb2NhAAAB6AAAAAwAAAAM'
    . 'ADQAW21heHAAAAFMAAAAGAAAACAABwAGbmFtZQAAAiwAAACIAAAA7etXQ75w'
    . 'b3N0AAACtAAAABcAAAAsAC8AaAABAAAAAQAAAWMeAF8PPPUAAwgAAAAAAOc+'
    . 'p9EAAAAA5z6n0QBkAAAFNgV4AAAAAwACAAAAAAAAeJxjYGRgYEv7l8bAwDqL'
    . 'IYUhhdWMgZEBFbACAFvrA3p4nGNgZGBgYGVgYQDRDAxMDGgAAAFjAA54nGNg'
    . 'ZhFlnMDAykAMYETm2Nvb2zMwMCgwJLKl/UtjYGBLY5yFkGWtAMsxAAC6PQWl'
    . 'AAAABAAAZAIAAAAFmgBkBM0AZAQAAGR4nGNgYGBiYGBgZmBgEGFgZmAE0ywM'
    . 'BgwMDBwMHGA5BQYnhsT//8EsRxDr/8P/B/8vBqsFAwDemgs8AAAAAAANAA0A'
    . 'GgAnADR4nGNgZEhhYGCew1rBwMzAYCyoKJjCbMFa8auDgQEsw2qGJMNyCUmG'
    . 'JRNZhhVJBptpAHkaEjQAAHicXYuxDoIwGAavaGpcnJh06ejChu/A5EBImBxK'
    . '+Msg0KTA+5uaOuA3fLnkcoDmiSJOkX8/LuNEnlhz5cYBdTyjuPNInHHhlVhT'
    . '8m6lcz5MprJz750zjSxrLcM22pBUMlEUydAidDg8gQlDhWWmx+NwGBqEhZUa'
    . 'YWBjxPJf7ZtfUeybD3j4Kyp4nGNgYsAPWBkYGJgZVBhUGVwAAjUAmAA=';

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

  /**
   * Returns the test font with other embedding permissions.
   *
   * @param int $fs_type
   *   The fsType value of the OS/2 table.
   */
  public static function fontWithPermissions(int $fs_type): string {
    $font = self::decode(self::TTF);
    $count = ord($font[4]) << 8 | ord($font[5]);
    for ($index = 0; $index < $count; $index++) {
      $entry = 12 + 16 * $index;
      if (substr($font, $entry, 4) === 'OS/2') {
        $offset = ord($font[$entry + 10]) << 8 | ord($font[$entry + 11]);
        return substr_replace($font, pack('n', $fs_type), $offset + 8, 2);
      }
    }
    throw new \LogicException('The test font has no OS/2 table.');
  }

}
