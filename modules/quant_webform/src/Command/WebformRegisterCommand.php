<?php

namespace Drupal\quant_webform\Command;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\quant_webform\Cli\WebformRegistration;
use Drupal\quant_webform\QuantFormsMapper;
use Drupal\quant_webform\QuantFormsRegistrar;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Registers Webforms with Quant Forms by publishing their pages (Drupal 12).
 */
#[AsCommand(
  name: self::NAME,
  description: 'Register Webforms with Quant Forms by publishing their pages now.',
  usages: ['', 'contact --opt-in'],
)]
final class WebformRegisterCommand {

  public const NAME = 'quant:webform-register';

  public function __construct(
    #[Autowire(service: 'entity_type.manager')]
    private readonly EntityTypeManagerInterface $entityTypeManager,
    #[Autowire(service: 'quant_webform.registrar')]
    private readonly QuantFormsRegistrar $registrar,
    #[Autowire(service: 'quant_webform.mapper')]
    private readonly QuantFormsMapper $mapper,
  ) {}

  /**
   * Registers the Webforms.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('One Webform id, or empty for every open, registered Webform.')]
    string $id = '',
    #[Option('Opt the named Webform in first (needs an id).')]
    bool $optIn = FALSE,
  ): int {
    $registration = new WebformRegistration($this->entityTypeManager, $this->registrar, $this->mapper);
    $ok = $registration->register($id, $optIn, [$output, 'writeln']);
    return $ok ? Command::SUCCESS : Command::FAILURE;
  }

}
