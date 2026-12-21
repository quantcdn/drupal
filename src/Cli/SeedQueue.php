<?php

namespace Drupal\quant\Cli;

use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\quant\CliDomainContext;
use Drupal\quant\Event\CollectEntitiesEvent;
use Drupal\quant\Event\CollectFilesEvent;
use Drupal\quant\Event\CollectRedirectsEvent;
use Drupal\quant\Event\CollectRoutesEvent;
use Drupal\quant\Event\CollectTaxonomyTermsEvent;
use Drupal\quant\Event\QuantCollectionEvents;
use Drupal\quant\PublishGuard;
use Drupal\quant\QuantQueueFactory;
use Drupal\quant\Seed;

/**
 * The seed queue operations behind the Quant CLI commands.
 *
 * Drush 13 (Drupal 11) and the dr console (Drupal 12) both call these, so the
 * two command sets behave the same. Output goes through a callable that takes
 * one line of Symfony console markup.
 *
 * @ingroup quant
 */
class SeedQueue {

  /**
   * The queue that holds the seed items.
   */
  const QUEUE = 'quant_seed_worker';

  /**
   * The seed settings copied into the form state for the collection events.
   */
  const CONFIG_KEYS = [
    'entity_node',
    'entity_node_languages',
    'entity_node_bundles',
    'entity_node_revisions',
    'entity_taxonomy_term',
    'theme_assets',
    'views_pages',
    'redirects',
    'routes',
    'routes_textarea',
    'file_paths',
    'file_paths_textarea',
    'robots',
    'export_sitemap',
    'lunr',
  ];

  /**
   * Returns the lock file location (project specific).
   *
   * Reads through the overridable config factory. getEditable() returns the
   * base values only, which on a multi-domain site gives every domain the
   * same lock file: the first seed run blocks all the others.
   */
  public static function lockFilePath() : string {
    $config = \Drupal::config('quant_api.settings');
    return sys_get_temp_dir() . '/' . $config->get('api_project') . '_quant_seed_worker.lock';
  }

  /**
   * Removes the seed lock file.
   *
   * @return bool
   *   TRUE when a lock file was removed.
   */
  public static function unlock() : bool {
    // The lock file is named after the resolved project, so the domain must
    // be negotiated before the path can be built.
    CliDomainContext::initialize();
    $path = static::lockFilePath();
    return file_exists($path) && unlink($path);
  }

  /**
   * Removes every item from the seed queue.
   */
  public static function clear() : void {
    QuantQueueFactory::getInstance()->get(static::QUEUE)->deleteQueue();
  }

  /**
   * Finds an executable CLI binary.
   *
   * @param string $name
   *   The binary name: drush or dr.
   * @param string $env
   *   The environment variable that can name the binary.
   *
   * @return string
   *   The path to the binary.
   */
  public static function findBinary(string $name, string $env) : string {
    $paths = [getenv($env)];
    foreach (explode(':', (string) getenv('PATH')) as $dir) {
      $paths[] = $dir . '/' . $name;
    }
    // Support composer locations.
    $paths[] = DRUPAL_ROOT . '/../vendor/bin/' . $name;
    $paths[] = DRUPAL_ROOT . '/vendor/bin/' . $name;
    $paths[] = getenv('HOME') . '/.composer/vendor/bin/' . $name;

    foreach (array_filter($paths) as $path) {
      if (is_file($path) && is_executable($path)) {
        return $path;
      }
    }
    throw new \RuntimeException(sprintf('Unable to find a valid %s binary, please specify $%s.', $name, $env));
  }

  /**
   * Runs the seed queue in parallel worker processes.
   *
   * @param string $command
   *   The shell command that runs the queue once, already escaped.
   * @param int $threads
   *   The number of worker processes.
   * @param callable $say
   *   Receives each output line.
   * @param string|null $cwd
   *   The working directory for the workers.
   *
   * @return bool
   *   FALSE when another seed run holds the lock.
   */
  public static function runWorkers(string $command, int $threads, callable $say, ?string $cwd = NULL) : bool {
    // Resolve per-domain config before anything reads the project name.
    $domainId = CliDomainContext::initialize();
    $lock = static::lockFilePath();

    if ($domainId) {
      $say(sprintf('<info>Active domain: %s. Publishing to project: %s.</info>', $domainId, CliDomainContext::getActiveProject()));
    }

    // Bail if another run is in progress.
    if (file_exists($lock)) {
      $say("<info>Seeding bailed. Another seed run is in progress (lockfile is present: {$lock})</info>");
      $say('<info>Run quant:unlock-queue to manually unlock the queue.</info>');
      return FALSE;
    }
    file_put_contents($lock, NULL);

    $procs = [];
    for ($i = 0; $i < $threads; $i++) {
      $procs[] = proc_open($command, [], $pipes, $cwd, NULL, ['bypass_shell' => TRUE]);
    }
    foreach (array_filter($procs) as $proc) {
      while (proc_get_status($proc)['running']) {
        usleep(100000);
      }
    }

    unlink($lock);
    $say('<info>Seeding complete.</info>');
    return TRUE;
  }

  /**
   * Collects the configured content into the seed queue.
   *
   * @param bool $reset
   *   Empty the queue first.
   * @param callable $say
   *   Receives each output line.
   *
   * @return int
   *   The number of items in the queue.
   */
  public static function prepare(bool $reset, callable $say) : int {
    // Resolve per-domain config before the seed settings are read, so that
    // each domain seeds with its own bundles, routes and file paths.
    $domainId = CliDomainContext::initialize();

    $say('Preparing seed...');
    if ($domainId) {
      $say(sprintf('Active domain: %s. Target project: %s.', $domainId, CliDomainContext::getActiveProject()));
    }

    // Stale node grants make every domain serve every page, so this seed
    // would collect another client's content and publish it here. It is
    // routed correctly, so nothing downstream reports a problem.
    if (PublishGuard::nodeGrantsAreStale()) {
      $say('<error>Domain Access grants are out of date. Every domain currently serves every page, so this seed will publish other sites\' content into this project. Rebuild permissions at /admin/reports/status first.</error>');
    }

    $queue = QuantQueueFactory::getInstance()->get(static::QUEUE);
    if ($reset) {
      $queue->deleteQueue();
    }

    static::collect(static::formState());

    $say('Successfully added [' . $queue->numberOfItems() . '] to the queue');
    return $queue->numberOfItems();
  }

  /**
   * Builds the form state the collection events read.
   */
  protected static function formState() : FormStateInterface {
    $config = \Drupal::config('quant.settings');
    $form_state = new FormState();
    foreach (static::CONFIG_KEYS as $key) {
      $form_state->setValue($key, $config->get($key));
    }
    return $form_state;
  }

  /**
   * Dispatches the collection events that the settings enable.
   */
  protected static function collect(FormStateInterface $form_state) : void {
    $dispatcher = \Drupal::service('event_dispatcher');
    $lunr = (bool) $form_state->getValue('lunr');

    if ($form_state->getValue('redirects')) {
      $dispatcher->dispatch(new CollectRedirectsEvent($form_state), QuantCollectionEvents::REDIRECTS);
    }
    if ($form_state->getValue('entity_node') || $form_state->getValue('entity_node_revisions')) {
      $dispatcher->dispatch(new CollectEntitiesEvent($form_state), QuantCollectionEvents::ENTITIES);
    }
    if ($form_state->getValue('entity_taxonomy_term')) {
      $dispatcher->dispatch(new CollectTaxonomyTermsEvent($form_state), QuantCollectionEvents::TAXONOMY_TERMS);
    }

    $event = new CollectRoutesEvent($form_state);
    $dispatcher->dispatch($event, QuantCollectionEvents::ROUTES);
    $routes = array_merge($lunr ? Seed::findLunrRoutes() : [], static::extraRoutes($form_state));
    foreach ($routes as $route) {
      $event->queueItem($route);
    }

    $event = new CollectFilesEvent($form_state);
    $dispatcher->dispatch($event, QuantCollectionEvents::FILES);
    foreach ($lunr ? Seed::findLunrAssets() : [] as $asset) {
      $event->queueItem($asset);
    }
  }

  /**
   * Returns the extra routes listed in the seed settings.
   */
  protected static function extraRoutes(FormStateInterface $form_state) : array {
    if (!$form_state->getValue('routes_textarea')) {
      return [];
    }
    $routes = array_map('trim', explode(PHP_EOL, (string) $form_state->getValue('routes')));
    return array_values(array_filter($routes, fn($route) => strpos($route, '/') === 0));
  }

}
