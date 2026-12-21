<?php

namespace Drupal\quant\Command;

use Drupal\quant\Cli\SeedQueue;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Collects the configured content into the Quant seed queue (Drupal 12).
 */
#[AsCommand(
  name: self::NAME,
  description: 'Add the content the Quant seed settings select to the seed queue.',
  aliases: ['quant-queue-seed'],
  usages: ['', '--reset=false'],
)]
final class SeedQueueCommand {

  public const NAME = 'quant:seed-queue';

  /**
   * Fills the queue.
   */
  public function __invoke(
    OutputInterface $output,
    #[Option('Empty the queue first: true or false.')]
    string $reset = 'true',
  ): int {
    SeedQueue::prepare($reset === 'true', [$output, 'writeln']);
    return Command::SUCCESS;
  }

}
