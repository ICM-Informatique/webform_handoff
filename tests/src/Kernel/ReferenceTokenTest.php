<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;
use Drupal\webform\WebformInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the handler gives a reference available as a token.
 */
#[Group('webform_handoff')]
#[RunTestsInSeparateProcesses]
final class ReferenceTokenTest extends KernelTestBase {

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
    $this->config('webform_handoff.settings')->set('reference_prefix', 'PS')->save();
  }

  /**
   * Tests the reference of a submission whose results are disabled.
   */
  public function testReferenceToken(): void {
    $webform = Webform::create([
      'id' => 'handoff_test',
      'title' => 'Handoff test',
      'elements' => "name:\n  '#type': textfield\n  '#title': Name\n",
      'handlers' => [
        'handoff' => [
          'id' => 'handoff',
          'handler_id' => 'handoff',
          'label' => 'Handoff',
          'notes' => '',
          'status' => TRUE,
          'conditions' => [],
          'weight' => 0,
          'settings' => [
            'recipient_handler' => '',
            'acknowledgement_handler' => '',
            'failure_display' => 'inline',
          ],
        ],
      ],
    ]);
    $webform->setSetting('results_disabled', TRUE);
    $webform->setSetting('confirmation_type', WebformInterface::CONFIRMATION_INLINE);
    $webform->save();

    $submission = WebformSubmission::create([
      'webform_id' => 'handoff_test',
      'data' => ['name' => 'Test visitor'],
    ]);
    $submission->save();

    // Results are disabled: the submission is not stored.
    self::assertNull($submission->id());

    $context = \Drupal::service('webform_handoff.context');
    $reference = $context->getReference($submission);
    self::assertIsString($reference);
    self::assertMatchesRegularExpression('/^PS-[2-9A-HJ-NP-Z]{4}-[2-9A-HJ-NP-Z]{4}$/', $reference);

    // Starting again returns the same reference.
    self::assertSame($reference, $context->start($submission));

    $replaced = \Drupal::token()->replace('Reference: [webform_submission:handoff-reference]', ['webform_submission' => $submission]);
    self::assertSame('Reference: ' . $reference, $replaced);
  }

  /**
   * Tests that untracked submissions have no reference.
   */
  public function testUntrackedSubmission(): void {
    $webform = Webform::create([
      'id' => 'untracked_test',
      'title' => 'Untracked test',
      'elements' => "name:\n  '#type': textfield\n  '#title': Name\n",
    ]);
    $webform->setSetting('results_disabled', TRUE);
    $webform->save();

    $submission = WebformSubmission::create([
      'webform_id' => 'untracked_test',
      'data' => ['name' => 'Test visitor'],
    ]);
    $submission->save();

    $context = \Drupal::service('webform_handoff.context');
    self::assertNull($context->getReference($submission));
    $replaced = \Drupal::token()->replace('[webform_submission:handoff-reference]', ['webform_submission' => $submission]);
    self::assertSame('[webform_submission:handoff-reference]', $replaced);
  }

}
