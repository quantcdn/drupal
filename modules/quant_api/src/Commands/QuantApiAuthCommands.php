<?php

namespace Drupal\quant_api\Commands;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\quant_api\Cli\AuthStatus;
use Drupal\quant_api\Credentials;
use Drupal\quant_api\OAuth\AuthService;
use Drupal\quant_api\OAuth\OAuthTokenStore;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for the Quant API connection.
 */
class QuantApiAuthCommands extends DrushCommands {

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected Credentials $credentials,
    protected AuthService $auth,
    protected OAuthTokenStore $tokenStore,
  ) {
    parent::__construct();
  }

  /**
   * Shows how this site connects to Quant. Never prints a token.
   *
   * @command quant:auth-status
   * @usage drush quant:auth-status
   *   Show the platform, the project and the connection method.
   */
  public function authStatus() {
    $rows = AuthStatus::rows($this->configFactory, $this->credentials, $this->auth, $this->tokenStore);
    $this->io()->writeln(AuthStatus::lines($rows));
  }

}
