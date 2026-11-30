<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\webform_handoff\ReferenceGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Tests the reference generator.
 */
#[CoversClass(ReferenceGenerator::class)]
#[Group('webform_handoff')]
final class ReferenceGeneratorTest extends UnitTestCase {

  /**
   * Tests the format of generated references.
   */
  public function testFormat(): void {
    $generator = new ReferenceGenerator();
    for ($i = 0; $i < 200; $i++) {
      $reference = $generator->generate('PS');
      self::assertMatchesRegularExpression('/^PS-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{4}-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{4}$/', $reference);
    }
  }

  /**
   * Tests that the alphabet has 32 distinct, unambiguous characters.
   */
  public function testAlphabet(): void {
    $characters = str_split(ReferenceGenerator::ALPHABET);
    self::assertCount(32, array_unique($characters));
    foreach (['0', 'O', '1', 'I'] as $ambiguous) {
      self::assertStringNotContainsString($ambiguous, ReferenceGenerator::ALPHABET);
    }
  }

  /**
   * Tests that a seeded generator is reproducible.
   */
  public function testSeededGeneratorIsReproducible(): void {
    $first = new ReferenceGenerator(new Randomizer(new Mt19937(42)));
    $second = new ReferenceGenerator(new Randomizer(new Mt19937(42)));
    self::assertSame($first->generate('WH'), $second->generate('WH'));
  }

  /**
   * Tests that invalid prefixes are rejected.
   */
  #[DataProvider('invalidPrefixProvider')]
  public function testInvalidPrefix(string $prefix): void {
    $this->expectException(\InvalidArgumentException::class);
    (new ReferenceGenerator())->generate($prefix);
  }

  /**
   * Provides invalid prefixes.
   *
   * @return array<string, array{string}>
   *   The invalid prefixes.
   */
  public static function invalidPrefixProvider(): array {
    return [
      'empty' => [''],
      'lowercase' => ['ps'],
      'too long' => ['ABCDEFGHI'],
      'separator' => ['P-S'],
      'space' => ['P S'],
    ];
  }

}
