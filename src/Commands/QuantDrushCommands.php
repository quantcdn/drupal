<?php

namespace Drupal\quant\Commands;

use Drupal\quant\Cli\SeedQueue;
use Drush\Commands\DrushCommands;
use Drush\Drush;

/**
 * Drush 13 commands for Drupal 11.
 *
 * Drupal 12 runs the same operations through the dr console commands in
 * src/Command. Both call \Drupal\quant\Cli\SeedQueue.
 *
 * @package Drupal\quant\Commands
 */
class QuantDrushCommands extends DrushCommands {

  /**
   * Returns the options forked workers must inherit from this process.
   *
   * Forked workers start as bare drush processes that share nothing with
   * their parent. Without --uri the worker boots on the default domain, so
   * per-domain config overrides resolve to the base project and every
   * domain's content is published there.
   *
   * @return string
   *   Options to append to the forked command, escaped for the shell.
   */
  private function getForkOptions() : string {
    $options = [];
    $bootstrapManager = Drush::bootstrapManager();

    if ($uri = $bootstrapManager->getUri()) {
      $options[] = '--uri=' . escapeshellarg($uri);
    }

    if ($root = $bootstrapManager->getRoot()) {
      $options[] = '--root=' . escapeshellarg($root);
    }

    return $options ? ' ' . implode(' ', $options) : '';
  }

  /**
   * Drush command that executes the Quant queue.
   *
   * @command quant:run-queue
   * @aliases quant-queue-run
   * @option threads
   *   Number of threads to use (default 5)
   * @usage quant:run-queue --threads=5
   */
  public function message($options = ['threads' => 5]) {
    $this->output()->writeln("<info>Forking seed worker.</info>");
    $drushPath = SeedQueue::findBinary('drush', 'DRUSH_PATH');
    $this->output()->writeln("<comment>Using drush binary at $drushPath. Override with \$DRUSH_PATH if required.</comment>");
    $cmd = escapeshellarg($drushPath) . ' queue:run ' . SeedQueue::QUEUE . $this->getForkOptions();
    SeedQueue::runWorkers($cmd, (int) $options['threads'], [$this->output(), 'writeln']);
  }

  /**
   * Unlock Quant queue.
   *
   * @command quant:unlock-queue
   * @aliases quant-queue-unlock
   * @usage quant:unlock-queue
   */
  public function unlock($options = []) {
    SeedQueue::unlock();
    $this->output()->writeln("Unlocked Quant queue.");
  }

  /**
   * Clear the Quant queue.
   *
   * @command quant:clear-queue
   * @aliases quant-queue-clear
   * @usage quant:clear-queue
   */
  public function clear($options = []) {
    SeedQueue::clear();
    $this->output()->writeln("Removed all items from Quant queue.");
  }

  /**
   * Drush command to prepare the seed.
   *
   * @command quant:seed-queue
   * @aliases quant-queue-seed
   * @options reset
   *   Reset the current queue.
   * @usage quant:seed-queue
   */
  public function prepare($options = ['reset' => 'true']) {
    SeedQueue::prepare($options['reset'] == 'true', [$this->output(), 'writeln']);
  }

}
