<?php

namespace Drupal\anonymous_login_extranet;

/**
 * Normalizes the paths stored in the module settings.
 */
final class ConfiguredPaths {

  /**
   * Converts the stored paths to a list of non-empty, trimmed paths.
   *
   * @param mixed $paths
   *   The paths, as an array or as a string with one path per line.
   *
   * @return string[]
   *   The paths.
   */
  public static function normalize($paths): array {
    if (is_string($paths)) {
      $paths = preg_split('/\R/', $paths);
    }
    if (!is_array($paths)) {
      return [];
    }

    $paths = array_map('trim', array_filter($paths, 'is_string'));
    return array_values(array_filter($paths, 'strlen'));
  }

}
