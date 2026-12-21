<?php

namespace Drupal\quant_webform\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\quant_webform\Cli\WebformRegistration;
use Drupal\quant_webform\QuantFormsMapper;
use Drupal\quant_webform\QuantFormsRegistrar;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for Quant Forms.
 */
class QuantWebformCommands extends DrushCommands {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected QuantFormsRegistrar $registrar,
    protected QuantFormsMapper $mapper,
  ) {
    parent::__construct();
  }

  /**
   * Registers Webforms with Quant Forms by publishing their pages now.
   *
   * @param string $id
   *   One Webform id, or empty for every open, registered Webform.
   * @param array $options
   *   The options.
   *
   * @command quant:webform-register
   * @option opt-in Opt the named Webform in first (needs an id).
   * @usage drush quant:webform-register
   *   Register every Webform that is opted in.
   * @usage drush quant:webform-register contact --opt-in
   *   Opt the contact form in, then register it.
   */
  public function register(string $id = '', array $options = ['opt-in' => FALSE]) {
    $registration = new WebformRegistration($this->entityTypeManager, $this->registrar, $this->mapper);
    $ok = $registration->register($id, (bool) $options['opt-in'], [$this->io(), 'writeln']);
    return $ok ? self::EXIT_SUCCESS : self::EXIT_FAILURE;
  }

}
