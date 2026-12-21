<?php

namespace Drupal\quant\Command;

use Drupal\quant\Cli\SeedQueue;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Removes the Quant seed lock (Drupal 12).
 */
#[AsCommand(
  name: self::NAME,
  description: 'Unlock the Quant seed queue after a run that did not finish.',
  aliases: ['quant-queue-unlock'],
)]
final class UnlockQueueCommand {

  public const NAME = 'quant:unlock-queue';

  /**
   * Removes the lock file.
   */
  public function __invoke(OutputInterface $output): int {
    SeedQueue::unlock();
    $output->writeln('Unlocked Quant queue.');
    return Command::SUCCESS;
  }

}
