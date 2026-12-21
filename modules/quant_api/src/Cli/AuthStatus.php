<?php

namespace Drupal\quant_api\Cli;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\quant_api\Credentials;
use Drupal\quant_api\OAuth\AuthService;
use Drupal\quant_api\OAuth\OAuthTokenStore;

/**
 * Builds the quant:auth-status report for Drush 13 and the dr console.
 */
class AuthStatus {

  /**
   * Returns the report rows, label to value. Never includes a token.
   */
  public static function rows(ConfigFactoryInterface $configFactory, Credentials $credentials, AuthService $auth, OAuthTokenStore $tokenStore) : array {
    $config = $configFactory->get('quant_api.settings');
    $oauth = $credentials->usesOauth($config) && !$config->hasOverrides('api_token');
    $rows = [
      'Platform' => (string) $config->get('platform'),
      'API endpoint' => Credentials::redact($credentials->getEndpoint($config)) . (Credentials::endpointOverride() !== '' ? ' (settings.php)' : ''),
      'Organization' => (string) $config->get('api_account'),
      'Project' => (string) $config->get('api_project'),
      'Method' => $oauth ? 'Log in to Quant' : ($config->hasOverrides('api_token') ? 'Project token (settings.php)' : 'Project token'),
      'Token available' => $credentials->hasToken($config) ? 'yes' : 'no',
    ];
    if ($oauth) {
      $expires = (int) $tokenStore->get(OAuthTokenStore::EXPIRES_AT);
      $rows['Login expires'] = $expires ? date('Y-m-d H:i', $expires) : '-';
      $rows['Needs a new login'] = $auth->getReconnectReason() ?? 'no';
    }
    return $rows;
  }

  /**
   * Formats the rows as lines of aligned text.
   */
  public static function lines(array $rows) : array {
    $lines = [];
    foreach ($rows as $label => $value) {
      $lines[] = sprintf('%-18s %s', $label . ':', $value);
    }
    return $lines;
  }

}
