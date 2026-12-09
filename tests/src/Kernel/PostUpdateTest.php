<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\file\Entity\File;
use Drupal\webform_handoff\FailureReceipt;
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

    // The settings as the first version of the receipt saved them. They are
    // written to the storage directly: they no longer match the schema.
    $storage = \Drupal::service('config.storage');
    $data = $storage->read('webform_handoff.settings');
    self::assertIsArray($data);
    foreach (array_keys($data) as $key) {
      if (is_string($key) && str_starts_with($key, 'pdf_')) {
        unset($data[$key]);
      }
    }
    $data['pdf_page_size'] = 'letter';
    $data['pdf_logo'] = (int) $logo->id();
    $data['pdf_logo_width'] = 60;
    $data['pdf_header'] = "Test pharmacy\nTest street 1";
    $data['pdf_footer'] = 'Test footer';
    $storage->write('webform_handoff.settings', $data);
    \Drupal::configFactory()->reset('webform_handoff.settings');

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
    $list = $usage->listUsage($logo)['webform_handoff'] ?? [];
    self::assertIsArray($list);
    $list = $list['webform_handoff_settings'] ?? [];
    self::assertIsArray($list);
    self::assertArrayHasKey('pdf_header_logo', $list);
    self::assertArrayNotHasKey('logo', $list);
  }

  /**
   * Tests that the blocks of the receipt get their default settings.
   */
  public function testPdfBlocks(): void {
    $storage = \Drupal::service('config.storage');
    $data = $storage->read('webform_handoff.settings');
    self::assertIsArray($data);
    unset($data['pdf_blocks'], $data['pdf_note']);
    $storage->write('webform_handoff.settings', $data);
    \Drupal::configFactory()->reset('webform_handoff.settings');

    \Drupal::moduleHandler()->loadInclude('webform_handoff', 'php', 'webform_handoff.post_update');
    webform_handoff_post_update_pdf_blocks();

    $settings = $this->config('webform_handoff.settings')->getRawData();
    self::assertIsArray($settings['pdf_blocks']);
    self::assertSame(FailureReceipt::BLOCKS, array_column($settings['pdf_blocks'], 'id'));
    self::assertSame(['id' => 'note', 'enabled' => FALSE, 'align' => 'left'], $settings['pdf_blocks'][5]);
    self::assertSame('', $settings['pdf_note']);
  }

  /**
   * Tests that the fonts of the receipt get their default settings.
   */
  public function testPdfFonts(): void {
    $storage = \Drupal::service('config.storage');
    $data = $storage->read('webform_handoff.settings');
    self::assertIsArray($data);
    unset($data['pdf_font_regular'], $data['pdf_font_bold']);
    $storage->write('webform_handoff.settings', $data);
    \Drupal::configFactory()->reset('webform_handoff.settings');

    \Drupal::moduleHandler()->loadInclude('webform_handoff', 'php', 'webform_handoff.post_update');
    webform_handoff_post_update_pdf_fonts();

    $settings = $this->config('webform_handoff.settings')->getRawData();
    self::assertSame(0, $settings['pdf_font_regular']);
    self::assertSame(0, $settings['pdf_font_bold']);
  }

}
