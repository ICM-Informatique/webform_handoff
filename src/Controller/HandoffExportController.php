<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\webform_handoff\HandoffExporter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Downloads the handoff records as CSV or JSON.
 */
final class HandoffExportController extends ControllerBase {

  /**
   * Constructs a HandoffExportController.
   *
   * @param \Drupal\webform_handoff\HandoffExporter $exporter
   *   The exporter.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    protected HandoffExporter $exporter,
    protected TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('webform_handoff.exporter'),
      $container->get('datetime.time'),
    );
  }

  /**
   * Returns the export as a file to download.
   */
  public function download(string $format): StreamedResponse {
    if (!in_array($format, HandoffExporter::FORMATS, TRUE)) {
      throw new NotFoundHttpException();
    }
    $exporter = $this->exporter;
    $response = new StreamedResponse(static function () use ($exporter, $format): void {
      $stream = fopen('php://output', 'wb');
      if ($stream !== FALSE) {
        $exporter->export($format, $stream);
        fclose($stream);
      }
    });
    $file_name = HandoffExporter::fileName($format, $this->time->getRequestTime());
    $response->headers->set('Content-Type', $format === 'csv' ? 'text/csv; charset=utf-8' : 'application/json');
    $response->headers->set('Content-Disposition', 'attachment; filename="' . $file_name . '"');
    $response->headers->set('Cache-Control', 'no-store, private');
    $response->headers->set('X-Content-Type-Options', 'nosniff');
    return $response;
  }

}
