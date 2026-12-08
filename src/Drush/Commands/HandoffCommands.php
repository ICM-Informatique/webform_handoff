<?php

declare(strict_types=1);

namespace Drupal\webform_handoff\Drush\Commands;

use Drupal\webform_handoff\HandoffExporter;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drush commands of Webform Handoff.
 */
final class HandoffCommands extends DrushCommands {

  /**
   * Constructs a HandoffCommands object.
   *
   * @param \Drupal\webform_handoff\HandoffExporter $exporter
   *   The exporter.
   */
  public function __construct(
    private readonly HandoffExporter $exporter,
  ) {
    parent::__construct();
  }

  /**
   * Creates the commands.
   */
  public static function create(ContainerInterface $container): self {
    $exporter = $container->get('webform_handoff.exporter');
    assert($exporter instanceof HandoffExporter);
    return new self($exporter);
  }

  /**
   * Exports the handoff records as CSV or JSON.
   *
   * @param array<string, mixed> $options
   *   The command options.
   *
   * @return int
   *   The exit code.
   */
  #[CLI\Command(name: 'webform-handoff:export', aliases: ['whx'])]
  #[CLI\Option(name: 'format', description: 'The format: csv or json.')]
  #[CLI\Option(name: 'output', description: 'The file to write. Without it, the export is printed.')]
  #[CLI\Usage(name: 'drush webform-handoff:export --format=json --output=/tmp/handoff.json', description: 'Export the records as JSON to a file.')]
  public function export(array $options = ['format' => 'csv', 'output' => '']): int {
    $format = is_string($options['format'] ?? NULL) ? $options['format'] : 'csv';
    if (!in_array($format, HandoffExporter::FORMATS, TRUE)) {
      throw new \InvalidArgumentException('The format must be csv or json.');
    }
    $output = is_string($options['output'] ?? NULL) ? $options['output'] : '';
    $stream = fopen($output === '' ? 'php://stdout' : $output, 'wb');
    if ($stream === FALSE) {
      throw new \RuntimeException('The output file could not be opened.');
    }
    $this->exporter->export($format, $stream);
    fclose($stream);
    return self::EXIT_SUCCESS;
  }

}
