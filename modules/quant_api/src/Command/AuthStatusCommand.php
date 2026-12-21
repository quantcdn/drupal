<?php

namespace Drupal\quant_api\Command;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\quant_api\Cli\AuthStatus;
use Drupal\quant_api\Credentials;
use Drupal\quant_api\OAuth\AuthService;
use Drupal\quant_api\OAuth\OAuthTokenStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Shows how this site connects to Quant (Drupal 12). Never prints a token.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Show the platform, the project and the connection method.',
)]
final class AuthStatusCommand {

  public const NAME = 'quant:auth-status';

  public function __construct(
    #[Autowire(service: 'config.factory')]
    private readonly ConfigFactoryInterface $configFactory,
    #[Autowire(service: 'quant_api.credentials')]
    private readonly Credentials $credentials,
    #[Autowire(service: 'quant_api.oauth')]
    private readonly AuthService $auth,
    #[Autowire(service: 'quant_api.oauth_store')]
    private readonly OAuthTokenStore $tokenStore,
  ) {}

  /**
   * Prints the report.
   */
  public function __invoke(OutputInterface $output): int {
    $rows = AuthStatus::rows($this->configFactory, $this->credentials, $this->auth, $this->tokenStore);
    $output->writeln(AuthStatus::lines($rows));
    return Command::SUCCESS;
  }

}
