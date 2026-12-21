<?php

namespace Drupal\quant\Command;

use Drupal\quant\Cli\SeedQueue;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Empties the Quant seed queue (Drupal 12).
 */
#[AsCommand(
  name: self::NAME,
  description: 'Remove all items from the Quant seed queue.',
  aliases: ['quant-queue-clear'],
)]
final class ClearQueueCommand {

  public const NAME = 'quant:clear-queue';

  /**
   * Deletes the queue.
   */
  public function __invoke(OutputInterface $output): int {
    SeedQueue::clear();
    $output->writeln('Removed all items from Quant queue.');
    return Command::SUCCESS;
  }

}
