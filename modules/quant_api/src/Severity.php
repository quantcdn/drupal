<?php

namespace Drupal\quant_api;

/**
 * Returns a hook_requirements() severity on every supported Drupal version.
 *
 * Drupal 11.2 added the RequirementSeverity enum. Drupal 12 removed the
 * REQUIREMENT_* constants. Drupal 11.0 and 11.1 have only the constants.
 */
class Severity {

  /**
   * The enum class that Drupal 11.2 and later provide.
   */
  const ENUM = '\Drupal\Core\Extension\Requirement\RequirementSeverity';

  /**
   * Returns the severity for a level: Info, OK, Warning or Error.
   *
   * @param string $level
   *   The enum case name.
   *
   * @return mixed
   *   The enum case, or the integer constant on Drupal 11.0 and 11.1.
   */
  public static function get(string $level) : mixed {
    if (enum_exists(static::ENUM)) {
      return constant(static::ENUM . '::' . $level);
    }
    return constant('REQUIREMENT_' . strtoupper($level));
  }

}
