<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Pdf;

/**
 * An image that can be placed in a PDF without converting it.
 *
 * Grey and colour JPEG images are copied as they are. PNG images are accepted
 * when their compressed data can be copied as well: 8 bits per channel, grey
 * or colour, without transparency, palette or interlacing.
 */
final class PdfImage {

  /**
   * Constructs a PdfImage.
   *
   * @param int $width
   *   The width, in pixels.
   * @param int $height
   *   The height, in pixels.
   * @param string $colorSpace
   *   The PDF colour space: DeviceGray or DeviceRGB.
   * @param string $filter
   *   The PDF filter: DCTDecode or FlateDecode.
   * @param string $data
   *   The compressed image data.
   * @param string $decodeParameters
   *   The PDF decode parameters, or an empty string.
   */
  private function __construct(
    public readonly int $width,
    public readonly int $height,
    public readonly string $colorSpace,
    public readonly string $filter,
    public readonly string $data,
    public readonly string $decodeParameters = '',
  ) {}

  /**
   * Reads an image from its content.
   *
   * @throws \InvalidArgumentException
   *   When the image is not a supported JPEG or PNG image.
   */
  public static function fromString(string $content): self {
    if (str_starts_with($content, "\xFF\xD8")) {
      return self::fromJpeg($content);
    }
    if (str_starts_with($content, "\x89PNG\r\n\x1A\n")) {
      return self::fromPng($content);
    }
    throw new \InvalidArgumentException('The image must be a JPEG or PNG image.');
  }

  /**
   * Reads a JPEG image.
   */
  private static function fromJpeg(string $content): self {
    $offset = 2;
    $length = strlen($content);
    while ($offset + 4 <= $length) {
      if ($content[$offset] !== "\xFF") {
        break;
      }
      $marker = ord($content[$offset + 1]);
      // Markers without a length.
      if ($marker === 0xD8 || ($marker >= 0xD0 && $marker <= 0xD7) || $marker === 0x01 || $marker === 0xFF) {
        $offset += $marker === 0xFF ? 1 : 2;
        continue;
      }
      $segment = self::uint16($content, $offset + 2);
      // Start of frame markers, except DHT, JPG and DAC.
      if ($marker >= 0xC0 && $marker <= 0xCF && !in_array($marker, [0xC4, 0xC8, 0xCC], TRUE)) {
        if ($offset + 10 > $length) {
          break;
        }
        $height = self::uint16($content, $offset + 5);
        $width = self::uint16($content, $offset + 7);
        $components = ord($content[$offset + 9]);
        $color_space = match ($components) {
          1 => 'DeviceGray',
          3 => 'DeviceRGB',
          default => throw new \InvalidArgumentException('Only grey or colour JPEG images are supported.'),
        };
        if ($width === 0 || $height === 0) {
          break;
        }
        return new self($width, $height, $color_space, 'DCTDecode', $content);
      }
      $offset += 2 + $segment;
    }
    throw new \InvalidArgumentException('The JPEG image could not be read.');
  }

  /**
   * Reads a PNG image.
   */
  private static function fromPng(string $content): self {
    $offset = 8;
    $length = strlen($content);
    $header = NULL;
    $data = '';
    while ($offset + 8 <= $length) {
      $chunk_length = self::uint32($content, $offset);
      $type = substr($content, $offset + 4, 4);
      if ($offset + 12 + $chunk_length > $length) {
        throw new \InvalidArgumentException('The PNG image is truncated.');
      }
      $chunk = substr($content, $offset + 8, $chunk_length);
      if ($type === 'IHDR') {
        $header = $chunk;
      }
      elseif ($type === 'IDAT') {
        $data .= $chunk;
      }
      elseif ($type === 'tRNS') {
        throw new \InvalidArgumentException('PNG images with transparency are not supported.');
      }
      elseif ($type === 'IEND') {
        break;
      }
      $offset += 12 + $chunk_length;
    }
    if ($header === NULL || strlen($header) !== 13 || $data === '') {
      throw new \InvalidArgumentException('The PNG image could not be read.');
    }
    $width = self::uint32($header, 0);
    $height = self::uint32($header, 4);
    $bit_depth = ord($header[8]);
    $color_type = ord($header[9]);
    $interlace = ord($header[12]);
    if ($width === 0 || $height === 0 || $bit_depth !== 8 || $interlace !== 0) {
      throw new \InvalidArgumentException('Only non-interlaced PNG images with 8 bits per channel are supported.');
    }
    [$color_space, $colors] = match ($color_type) {
      0 => ['DeviceGray', 1],
      2 => ['DeviceRGB', 3],
      default => throw new \InvalidArgumentException('Only grey or colour PNG images without transparency or palette are supported.'),
    };
    $parameters = sprintf('<< /Predictor 15 /Colors %d /BitsPerComponent 8 /Columns %d >>', $colors, $width);
    return new self($width, $height, $color_space, 'FlateDecode', $data, $parameters);
  }

  /**
   * Reads a big-endian 16-bit integer.
   */
  private static function uint16(string $content, int $offset): int {
    $bytes = substr($content, $offset, 2);
    return strlen($bytes) === 2 ? (ord($bytes[0]) << 8) | ord($bytes[1]) : 0;
  }

  /**
   * Reads a big-endian 32-bit integer.
   */
  private static function uint32(string $content, int $offset): int {
    $bytes = substr($content, $offset, 4);
    if (strlen($bytes) !== 4) {
      return 0;
    }
    return (ord($bytes[0]) << 24) | (ord($bytes[1]) << 16) | (ord($bytes[2]) << 8) | ord($bytes[3]);
  }

}
