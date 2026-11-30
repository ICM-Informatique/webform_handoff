<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Random\Randomizer;

/**
 * Generates submission references such as WH-7KQ4-M2XP.
 *
 * The random part has 8 characters taken from an alphabet of 32 characters
 * that excludes the easily confused 0, O, 1 and I: 32^8, about 1.1 × 10^12,
 * possible values. Uniqueness is enforced where references are stored.
 */
final class ReferenceGenerator {

  /**
   * The characters used in the random part of a reference.
   */
  public const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

  /**
   * The pattern a reference prefix must match.
   */
  public const PREFIX_PATTERN = '/^[A-Z0-9]{1,8}$/';

  /**
   * The random number generator.
   */
  private readonly Randomizer $randomizer;

  /**
   * Constructs a ReferenceGenerator.
   *
   * @param \Random\Randomizer|null $randomizer
   *   The random number generator. Defaults to a cryptographically secure
   *   one; tests may pass a seeded generator.
   */
  public function __construct(?Randomizer $randomizer = NULL) {
    $this->randomizer = $randomizer ?? new Randomizer();
  }

  /**
   * Generates a reference.
   *
   * @param string $prefix
   *   The prefix: 1 to 8 uppercase letters or digits.
   *
   * @return string
   *   The reference, for example WH-7KQ4-M2XP.
   *
   * @throws \InvalidArgumentException
   *   When the prefix is not valid.
   */
  public function generate(string $prefix): string {
    if (preg_match(self::PREFIX_PATTERN, $prefix) !== 1) {
      throw new \InvalidArgumentException('The reference prefix must have 1 to 8 uppercase letters or digits.');
    }
    $random = $this->randomizer->getBytesFromString(self::ALPHABET, 8);
    return $prefix . '-' . substr($random, 0, 4) . '-' . substr($random, 4, 4);
  }

}
