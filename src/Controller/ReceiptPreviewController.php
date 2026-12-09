<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\webform_handoff\FailureReceipt;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the PDF receipt with the saved settings and a fictitious reference.
 */
final class ReceiptPreviewController extends ControllerBase {

  /**
   * Constructs a ReceiptPreviewController.
   *
   * @param \Drupal\webform_handoff\FailureReceipt $receipt
   *   The receipt builder.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    protected FailureReceipt $receipt,
    protected TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('webform_handoff.failure_receipt'),
      $container->get('datetime.time'),
    );
  }

  /**
   * Returns the preview, shown in the browser.
   */
  public function preview(): Response {
    $prefix = $this->config('webform_handoff.settings')->get('reference_prefix');
    $reference = (is_string($prefix) && $prefix !== '' ? $prefix : 'WH') . '-0000-0000';
    $response = new Response($this->receipt->build($reference, $this->time->getRequestTime()));
    $response->headers->set('Content-Type', 'application/pdf');
    $response->headers->set('Content-Disposition', 'inline; filename="' . FailureReceipt::fileName($reference) . '"');
    $response->headers->set('Cache-Control', 'no-store, private');
    $response->headers->set('X-Content-Type-Options', 'nosniff');
    return $response;
  }

}
