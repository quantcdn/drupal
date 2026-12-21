<?php

namespace Drupal\quant_webform\Cli;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\quant_webform\QuantFormsMapper;
use Drupal\quant_webform\QuantFormsRegistrar;
use Drupal\quant_webform\QuantFormsRegistry;

/**
 * Registers Webforms with Quant Forms for Drush 13 and the dr console.
 */
class WebformRegistration {

  use StringTranslationTrait;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected QuantFormsRegistrar $registrar,
    protected QuantFormsMapper $mapper,
  ) {}

  /**
   * Registers one Webform, or every open and opted-in Webform.
   *
   * @param string $id
   *   One Webform id, or empty for every Webform.
   * @param bool $optIn
   *   Opt the named Webform in first (needs an id).
   * @param callable $say
   *   Receives each output line.
   *
   * @return bool
   *   FALSE when the named Webform does not exist.
   */
  public function register(string $id, bool $optIn, callable $say) : bool {
    $storage = $this->entityTypeManager->getStorage('webform');
    $webforms = $id !== '' ? array_filter([$storage->load($id)]) : $storage->loadMultiple();
    if ($webforms === []) {
      $say((string) $this->t('<error>No Webform @id.</error>', ['@id' => $id]));
      return FALSE;
    }
    if ($optIn && $id !== '') {
      // Saving publishes the page through hook_webform_update().
      reset($webforms)->setThirdPartySetting('quant_webform', 'enabled', TRUE)->save();
      $say((string) $this->t('@id: opted in.', ['@id' => $id]));
    }
    foreach ($webforms as $webform) {
      $say($this->registerOne($webform));
    }
    return TRUE;
  }

  /**
   * Registers one Webform and returns the outcome line.
   */
  protected function registerOne($webform) : string {
    if (!$webform->isOpen() || !QuantFormsRegistry::isOptedIn($webform)) {
      return (string) $this->t('@id: skipped (closed, or not opted in: tick "Take submissions through Quant Forms" on the form, or use --opt-in).', ['@id' => $webform->id()]);
    }
    $pages = $this->registrar->pages($webform);
    $report = $this->mapper->map($webform, $pages[0] ?? '/');
    if (!$report['supported']) {
      return (string) $this->t('@id: not supported: @why', [
        '@id' => $webform->id(),
        '@why' => implode(' ', array_map('strval', $report['blocking'])),
      ]);
    }
    $count = $this->registrar->pushNow($webform);
    return (string) $this->t('@id: @count page(s) published (@pages).', [
      '@id' => $webform->id(),
      '@count' => $count,
      '@pages' => implode(', ', $pages) ?: '-',
    ]);
  }

}
