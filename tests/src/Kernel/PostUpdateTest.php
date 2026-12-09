<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\file\Entity\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the post update functions.
 */
#[Group('webform_handoff')]
#[RunTestsInSeparateProcesses]
final class PostUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * The settings of the first version of the receipt have no schema any more.
   *
   * @var bool
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    $this->installEntitySchema('user');
    $this->container->get('module_installer')->install(['webform_handoff']);
  }

  /**
   * Tests that the settings of the first version of the receipt are kept.
   */
  public function testPdfLayout(): void {
    file_put_contents('public://logo.png', 'logo');
    $logo = File::create([
      'uri' => 'public://logo.png',
      'filename' => 'logo.png',
      'status' => 1,
    ]);
    $logo->save();
    $usage = \Drupal::service('file.usage');
    $usage->add($logo, 'webform_handoff', 'webform_handoff_settings', 'logo');

    // The settings as the first version of the receipt saved them.
    $config = $this->config('webform_handoff.settings');
    foreach (array_keys($config->getRawData()) as $key) {
      if (is_string($key) && str_starts_with($key, 'pdf_')) {
        $config->clear($key);
      }
    }
    $config
      ->set('pdf_page_size', 'letter')
      ->set('pdf_logo', (int) $logo->id())
      ->set('pdf_logo_width', 60)
      ->set('pdf_header', "Test pharmacy\nTest street 1")
      ->set('pdf_footer', 'Test footer')
      ->save();

    \Drupal::moduleHandler()->loadInclude('webform_handoff', 'php', 'webform_handoff.post_update');
    webform_handoff_post_update_pdf_layout();

    $settings = $this->config('webform_handoff.settings')->getRawData();
    // The settings are renamed.
    self::assertSame((int) $logo->id(), $settings['pdf_header_logo']);
    self::assertSame(60, $settings['pdf_header_logo_width']);
    self::assertSame("Test pharmacy\nTest street 1", $settings['pdf_header_left']);
    self::assertSame('Test footer', $settings['pdf_footer_left']);
    foreach (['pdf_logo', 'pdf_logo_width', 'pdf_header', 'pdf_footer'] as $key) {
      self::assertArrayNotHasKey($key, $settings);
    }
    // The other settings keep their value or get their default value.
    self::assertSame('letter', $settings['pdf_page_size']);
    self::assertSame(20, $settings['pdf_margin']);
    self::assertSame(0, $settings['pdf_background']);
    self::assertSame('center', $settings['pdf_footer_logo_position']);
    self::assertTrue($settings['pdf_header_line']);
    self::assertSame('', $settings['pdf_header_center']);

    // The usage of the logo is recorded under the name of its setting.
    $list = $usage->listUsage($logo)['webform_handoff']['webform_handoff_settings'] ?? [];
    self::assertArrayHasKey('pdf_header_logo', $list);
    self::assertArrayNotHasKey('logo', $list);
  }

}
