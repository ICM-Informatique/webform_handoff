<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\webform_handoff\AlertSender;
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
    ]);
    $errors = $form_state->getErrors();
    self::assertArrayHasKey('reference_prefix', $errors);
    self::assertArrayHasKey('retention_days', $errors);
    self::assertArrayHasKey('alert_recipients', $errors);

    self::assertSame('WH', $this->storedSetting('reference_prefix'));
    self::assertNull(\Drupal::state()->get(AlertSender::STATE_RECIPIENTS));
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
   * Returns a setting as stored, not as held in memory by the form.
   */
  private function storedSetting(string $key): mixed {
    $data = \Drupal::service('config.storage')->read('webform_handoff.settings');
    return is_array($data) ? ($data[$key] ?? NULL) : NULL;
  }

  /**
   * Submits the settings form with the default values and some changes.
   *
   * @param array<string, string> $values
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
    ];
    foreach ($keys as $key) {
      $value = $config->get($key);
      $defaults[$key] = is_string($value) ? $value : '';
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
