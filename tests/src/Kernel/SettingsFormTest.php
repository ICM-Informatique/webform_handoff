<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\Tests\webform_handoff\Unit\Pdf\PdfFixtures;
use Drupal\file\Entity\File;
use Drupal\webform_handoff\AlertSender;
use Drupal\webform_handoff\FailureReceipt;
use Drupal\webform_handoff\Form\SettingsForm;
use Drupal\webform_handoff\Hook\HandoffHooks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the settings form.
 */
#[Group('webform_handoff')]
#[RunTestsInSeparateProcesses]
final class SettingsFormTest extends KernelTestBase {

  use UserCreationTrait;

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
   * Tests that valid settings are saved in the configuration and in State.
   */
  public function testSaveSettings(): void {
    $form_state = $this->submit([
      'reference_prefix' => 'PS',
      'retention_days' => '30',
      'contact_details' => " Phone 000 000 00 00 \n",
      'alert_recipients' => ' owner@example.com ,team@example.com,',
      'failure_screen_title' => 'Request not transmitted',
    ]);
    self::assertSame([], $form_state->getErrors());

    self::assertSame('PS', $this->storedSetting('reference_prefix'));
    self::assertSame(30, $this->storedSetting('retention_days'));
    self::assertSame('Request not transmitted', $this->storedSetting('failure_screen_title'));
    self::assertSame('Phone 000 000 00 00', \Drupal::state()->get(HandoffHooks::STATE_CONTACT));
    self::assertSame('owner@example.com, team@example.com', \Drupal::state()->get(AlertSender::STATE_RECIPIENTS));
  }

  /**
   * Tests that invalid settings are rejected.
   */
  public function testValidation(): void {
    $form_state = $this->submit([
      'reference_prefix' => 'ps-1',
      'retention_days' => '-1',
      'alert_recipients' => 'owner@example.com, not-an-address',
      'pdf_accent_color' => 'green',
    ]);
    $errors = $form_state->getErrors();
    self::assertArrayHasKey('reference_prefix', $errors);
    self::assertArrayHasKey('retention_days', $errors);
    self::assertArrayHasKey('alert_recipients', $errors);
    self::assertArrayHasKey('pdf_accent_color', $errors);

    self::assertSame('WH', $this->storedSetting('reference_prefix'));
    self::assertNull(\Drupal::state()->get(AlertSender::STATE_RECIPIENTS));
  }

  /**
   * Tests the settings of the PDF receipt, logo included.
   */
  public function testPdfSettings(): void {
    // The upload widget only accepts temporary files of the current user.
    $this->setUpCurrentUser([], ['administer webform handoff']);
    $logo = $this->createImage('logo.png', PdfFixtures::decode(PdfFixtures::PNG_RGB));
    $form_state = $this->submit([
      'pdf_page_size' => 'letter',
      'pdf_accent_color' => '#336699',
      'pdf_header_center' => "Test street 1\n1000 Test town",
      'pdf_header_logo_position' => 'center',
      // A checkbox submitted programmatically is unchecked with NULL.
      'pdf_footer_line' => NULL,
      // The upload widget passes the file IDs this way.
      'pdf_header_logo' => ['fids' => (string) $logo->id()],
    ]);
    self::assertSame([], $form_state->getErrors());
    self::assertSame('letter', $this->storedSetting('pdf_page_size'));
    self::assertSame('#336699', $this->storedSetting('pdf_accent_color'));
    self::assertSame('center', $this->storedSetting('pdf_header_logo_position'));
    self::assertFalse($this->storedSetting('pdf_footer_line'));
    self::assertSame((int) $logo->id(), $this->storedSetting('pdf_header_logo'));
    self::assertSame(0, $this->storedSetting('pdf_footer_logo'));
    $logo = File::load($logo->id());
    self::assertInstanceOf(File::class, $logo);
    self::assertTrue($logo->isPermanent());
    $usage = \Drupal::service('file.usage')->listUsage($logo)['webform_handoff'] ?? [];
    self::assertIsArray($usage);
    $usage = $usage['webform_handoff_settings'] ?? [];
    self::assertIsArray($usage);
    self::assertArrayHasKey('pdf_header_logo', $usage);

    // An image with transparency is refused, as logo or background.
    $transparent = $this->createImage('transparent.png', PdfFixtures::decode(PdfFixtures::PNG_RGBA));
    $form_state = $this->submit([
      'pdf_footer_logo' => ['fids' => (string) $transparent->id()],
      'pdf_background' => ['fids' => (string) $transparent->id()],
    ]);
    self::assertArrayHasKey('pdf_footer_logo', $form_state->getErrors());
    self::assertArrayHasKey('pdf_background', $form_state->getErrors());
  }

  /**
   * Creates a temporary image file.
   */
  private function createImage(string $name, string $content): File {
    $uri = 'public://' . $name;
    file_put_contents($uri, $content);
    $file = File::create([
      'uri' => $uri,
      'filename' => $name,
      'status' => 0,
      'uid' => \Drupal::currentUser()->id(),
    ]);
    $file->save();
    return $file;
  }

  /**
   * Tests that the settings page requires the administration permission.
   */
  public function testRoute(): void {
    \Drupal::service('router.builder')->rebuild();
    $route = \Drupal::service('router.route_provider')->getRouteByName('webform_handoff.settings');
    self::assertSame('/admin/config/services/webform-handoff', $route->getPath());
    self::assertSame('administer webform handoff', $route->getRequirement('_permission'));
  }

  /**
   * Tests the fonts of the receipt.
   */
  public function testFonts(): void {
    // The upload widget only accepts temporary files of the current user.
    $this->setUpCurrentUser([], ['administer webform handoff']);
    $regular = $this->createImage('regular.ttf', PdfFixtures::decode(PdfFixtures::TTF));
    $bold = $this->createImage('bold.woff', PdfFixtures::decode(PdfFixtures::WOFF));
    $form_state = $this->submit([
      'pdf_font_regular' => ['fids' => (string) $regular->id()],
      'pdf_font_bold' => ['fids' => (string) $bold->id()],
    ]);
    self::assertSame([], $form_state->getErrors());
    self::assertSame((int) $regular->id(), $this->storedSetting('pdf_font_regular'));
    self::assertSame((int) $bold->id(), $this->storedSetting('pdf_font_bold'));
    $regular = File::load($regular->id());
    self::assertInstanceOf(File::class, $regular);
    self::assertTrue($regular->isPermanent());
    $usage = \Drupal::service('file.usage')->listUsage($regular)['webform_handoff'] ?? [];
    self::assertIsArray($usage);
    $usage = $usage['webform_handoff_settings'] ?? [];
    self::assertIsArray($usage);
    self::assertArrayHasKey('pdf_font_regular', $usage);

    // A font whose license does not allow embedding is refused, as is a
    // file that is not a font.
    $restricted = $this->createImage('restricted.ttf', PdfFixtures::fontWithPermissions(0x0002));
    $other = $this->createImage('other.ttf', 'not a font');
    $form_state = $this->submit([
      'pdf_font_regular' => ['fids' => (string) $restricted->id()],
      'pdf_font_bold' => ['fids' => (string) $other->id()],
    ]);
    self::assertArrayHasKey('pdf_font_regular', $form_state->getErrors());
    self::assertArrayHasKey('pdf_font_bold', $form_state->getErrors());
  }

  /**
   * Tests the order and the settings of the blocks of the receipt body.
   */
  public function testBodyBlocks(): void {
    $form_state = $this->submit([
      'pdf_blocks' => [
        'title' => ['enabled' => 1, 'align' => 'center', 'weight' => '1'],
        'reference' => ['enabled' => 1, 'align' => 'right', 'weight' => '2'],
        'date' => ['enabled' => NULL, 'align' => 'left', 'weight' => '3'],
        'message' => ['enabled' => 1, 'align' => 'left', 'weight' => '-1'],
        'contact' => ['enabled' => 1, 'align' => 'left', 'weight' => '4'],
        'note' => ['enabled' => 1, 'align' => 'left', 'weight' => '5'],
      ],
      'pdf_note' => 'Keep this receipt.',
    ]);
    self::assertSame([], $form_state->getErrors());
    self::assertSame([
      ['id' => 'message', 'enabled' => TRUE, 'align' => 'left'],
      ['id' => 'title', 'enabled' => TRUE, 'align' => 'center'],
      ['id' => 'reference', 'enabled' => TRUE, 'align' => 'right'],
      ['id' => 'date', 'enabled' => FALSE, 'align' => 'left'],
      ['id' => 'contact', 'enabled' => TRUE, 'align' => 'left'],
      ['id' => 'note', 'enabled' => TRUE, 'align' => 'left'],
    ], $this->storedSetting('pdf_blocks'));
    self::assertSame('Keep this receipt.', $this->storedSetting('pdf_note'));

    // An alignment that is not offered is refused.
    $form_state = $this->submit([
      'pdf_blocks' => [
        'title' => ['enabled' => 1, 'align' => 'justify', 'weight' => '0'],
      ],
    ]);
    self::assertNotSame([], $form_state->getErrors());
  }

  /**
   * Returns a setting as stored, not as held in memory by the form.
   */
  private function storedSetting(string $key): mixed {
    $data = \Drupal::service('config.storage')->read('webform_handoff.settings');
    return is_array($data) ? ($data[$key] ?? NULL) : NULL;
  }

  /**
   * Submits the settings form with the default values and some changes.
   *
   * @param array<string, mixed> $values
   *   The values to change.
   */
  private function submit(array $values): FormStateInterface {
    $config = $this->config('webform_handoff.settings');
    $defaults = [];
    $keys = [
      'reference_prefix',
      'failure_screen_title',
      'failure_screen_message',
      'visitor_failure_subject',
      'visitor_failure_body',
      'alert_subject',
      'alert_body',
      'pdf_page_size',
      'pdf_accent_color',
      'pdf_header_left',
      'pdf_header_center',
      'pdf_header_right',
      'pdf_header_logo_position',
      'pdf_footer_left',
      'pdf_footer_center',
      'pdf_footer_right',
      'pdf_footer_logo_position',
      'pdf_note',
    ];
    foreach ($keys as $key) {
      $value = $config->get($key);
      $defaults[$key] = is_string($value) ? $value : '';
    }
    $defaults['pdf_margin'] = '20';
    $defaults['pdf_font_size'] = '11';
    $defaults['pdf_content_top'] = '0';
    $defaults['pdf_content_bottom'] = '0';
    $defaults['pdf_header_logo_width'] = '40';
    $defaults['pdf_footer_logo_width'] = '15';
    $defaults['pdf_header_line'] = 1;
    $defaults['pdf_footer_line'] = 1;
    $defaults['pdf_blocks'] = [];
    foreach (FailureReceipt::blockSettings($config->get('pdf_blocks')) as $weight => $block) {
      // A checkbox submitted programmatically is unchecked with NULL.
      $defaults['pdf_blocks'][$block['id']] = [
        'enabled' => $block['enabled'] ? 1 : NULL,
        'align' => $block['align'],
        'weight' => (string) $weight,
      ];
    }
    $defaults['retention_days'] = '365';
    $defaults['contact_details'] = '';
    $defaults['alert_recipients'] = '';

    $form_state = new FormState();
    $form_state->setValues($values + $defaults);
    \Drupal::formBuilder()->submitForm(SettingsForm::class, $form_state);
    return $form_state;
  }

}
