<?php

namespace Drupal\quant\Command;

use Drupal\quant\Cli\SeedQueue;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs the Quant seed queue in parallel dr processes (Drupal 12).
 */
#[AsCommand(
  name: self::NAME,
  description: 'Run the Quant seed queue in parallel worker processes.',
  aliases: ['quant-queue-run'],
  usages: ['--threads=5'],
)]
final class RunQueueCommand {

  public const NAME = 'quant:run-queue';

  /**
   * Forks the workers and waits for them.
   */
  public function __invoke(
    InputInterface $input,
    OutputInterface $output,
    #[Option('Number of worker processes.')]
    int $threads = 5,
  ): int {
    $output->writeln('<info>Forking seed worker.</info>');
    $dr = SeedQueue::findBinary('dr', 'DR_PATH');
    $output->writeln("<comment>Using dr binary at $dr. Override with \$DR_PATH if required.</comment>");

    // A forked worker shares nothing with this process. Without --url it
    // boots on the default domain, so per-domain config overrides resolve
    // to the base project and every domain publishes there.
    $command = escapeshellarg($dr) . ' queue:run ' . SeedQueue::QUEUE;
    $url = $input->hasOption('url') ? $input->getOption('url') : NULL;
    if ($url) {
      $command .= ' --url=' . escapeshellarg($url);
    }

    $done = SeedQueue::runWorkers($command, max(1, $threads), [$output, 'writeln'], DRUPAL_ROOT);
    return $done ? Command::SUCCESS : Command::FAILURE;
  }

}
