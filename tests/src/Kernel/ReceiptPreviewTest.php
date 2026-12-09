<?php

declare(strict_types=1);

namespace Drupal\Tests\webform_handoff\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\webform_handoff\Controller\ReceiptPreviewController;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the preview of the PDF receipt.
 */
#[Group('webform_handoff')]
#[RunTestsInSeparateProcesses]
final class ReceiptPreviewTest extends KernelTestBase {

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
    \Drupal::service('router.builder')->rebuild();
    // The first user is the administrator: create it so that the other users
    // have only their permissions.
    $this->createUser();
  }

  /**
   * Tests the preview and its access.
   */
  public function testPreview(): void {
    $this->config('webform_handoff.settings')->set('reference_prefix', 'PS')->save();
    $response = ReceiptPreviewController::create($this->container)->preview();
    self::assertSame('application/pdf', $response->headers->get('Content-Type'));
    self::assertSame('inline; filename="PS-0000-0000.pdf"', $response->headers->get('Content-Disposition'));
    $content = $response->getContent();
    self::assertIsString($content);
    self::assertStringStartsWith('%PDF-1.4', $content);
    self::assertStringContainsString('(PS-0000-0000) Tj', $content);

    $administrator = $this->createUser(['administer webform handoff']);
    $viewer = $this->createUser(['view webform handoff records']);
    $access = \Drupal::accessManager();
    self::assertTrue($access->checkNamedRoute('webform_handoff.receipt_preview', [], $administrator));
    self::assertFalse($access->checkNamedRoute('webform_handoff.receipt_preview', [], $viewer));
  }

}
