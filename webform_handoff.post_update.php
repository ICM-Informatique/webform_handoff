<?php

/**
 * @file
 * Post update functions for Webform Handoff.
 */

declare(strict_types=1);

use Drupal\Component\Serialization\Yaml;
use Drupal\file\FileInterface;

/**
 * Adds the layout settings of the PDF receipt.
 *
 * The header, the footer and their logo become zones; the settings of the
 * first version of the receipt are kept, and the new settings get their
 * default values.
 */
function webform_handoff_post_update_pdf_layout(): void {
  $config = \Drupal::configFactory()->getEditable('webform_handoff.settings');

  // Settings of the first version of the receipt.
  $renamed = [
    'pdf_logo' => 'pdf_header_logo',
    'pdf_logo_width' => 'pdf_header_logo_width',
    'pdf_header' => 'pdf_header_left',
    'pdf_footer' => 'pdf_footer_left',
  ];
  foreach ($renamed as $old => $new) {
    $value = $config->get($old);
    if ($value !== NULL && $config->get($new) === NULL) {
      $config->set($new, $value);
    }
    $config->clear($old);
  }

  // Default values of the other settings.
  $path = \Drupal::service('extension.list.module')->getPath('webform_handoff') . '/config/install/webform_handoff.settings.yml';
  $content = file_get_contents($path);
  $defaults = is_string($content) ? Yaml::decode($content) : [];
  foreach (is_array($defaults) ? $defaults : [] as $key => $value) {
    if (is_string($key) && str_starts_with($key, 'pdf_') && $config->get($key) === NULL) {
      $config->set($key, $value);
    }
  }
  $config->save();

  // The usage of the logo is now recorded under the name of its setting.
  $logo = $config->get('pdf_header_logo');
  if (is_numeric($logo) && (int) $logo > 0) {
    $file = \Drupal::entityTypeManager()->getStorage('file')->load((int) $logo);
    if ($file instanceof FileInterface) {
      $usage = \Drupal::service('file.usage');
      $usage->delete($file, 'webform_handoff', 'webform_handoff_settings', 'logo');
      $usage->add($file, 'webform_handoff', 'webform_handoff_settings', 'pdf_header_logo');
    }
  }
}

/**
 * Adds the order and the settings of the blocks of the PDF receipt.
 */
function webform_handoff_post_update_pdf_blocks(): void {
  _webform_handoff_add_default_settings(['pdf_blocks', 'pdf_note']);
}

/**
 * Adds the fonts of the PDF receipt.
 */
function webform_handoff_post_update_pdf_fonts(): void {
  _webform_handoff_add_default_settings(['pdf_font_regular', 'pdf_font_bold']);
}

/**
 * Adds settings missing from the configuration, with their default values.
 *
 * @param list<string> $keys
 *   The settings.
 */
function _webform_handoff_add_default_settings(array $keys): void {
  $config = \Drupal::configFactory()->getEditable('webform_handoff.settings');
  $path = \Drupal::service('extension.list.module')->getPath('webform_handoff') . '/config/install/webform_handoff.settings.yml';
  $content = file_get_contents($path);
  $defaults = is_string($content) ? Yaml::decode($content) : [];
  if (!is_array($defaults)) {
    return;
  }
  foreach ($keys as $key) {
    if ($config->get($key) === NULL && array_key_exists($key, $defaults)) {
      $config->set($key, $defaults[$key]);
    }
  }
  $config->save();
}
