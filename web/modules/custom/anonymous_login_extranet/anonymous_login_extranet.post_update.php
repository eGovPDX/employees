<?php

/**
 * @file
 * Post update functions for the anonymous_login_extranet module.
 */

use Drupal\anonymous_login_extranet\ConfiguredPaths;

/**
 * Changing the format for storing paths in the configuration.
 */
function anonymous_login_extranet_post_update_path_array() {
  $config = \Drupal::configFactory()->getEditable('anonymous_login_extranet.settings');
  $config->set('paths', ConfiguredPaths::normalize($config->get('paths')))->save();
}

/**
 * Converts paths that are still stored as a string to a list.
 */
function anonymous_login_extranet_post_update_paths_string_to_list() {
  $config = \Drupal::configFactory()->getEditable('anonymous_login_extranet.settings');
  if (is_string($config->get('paths'))) {
    $config->set('paths', ConfiguredPaths::normalize($config->get('paths')))->save();
  }
}

/**
 * Adds the setting for only redirecting paths that exist.
 */
function anonymous_login_extranet_post_update_add_validate_paths() {
  $config = \Drupal::configFactory()->getEditable('anonymous_login_extranet.settings');
  if ($config->get('validate_paths') === NULL) {
    $config->set('validate_paths', FALSE)->save();
  }
}
