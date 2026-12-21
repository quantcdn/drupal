<?php

namespace Drupal\quant_tome\Command;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\quant\CliDomainContext;
use Drupal\quant\Command\RunQueueCommand;
use Drupal\quant_tome\QuantTomeBatch;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Route;

/**
 * Deploys a Tome static build to Quant (Drupal 12).
 */
#[AsCommand(
  name: self::NAME,
  description: 'Deploy a Tome static build to Quant.',
)]
final class TomeDeployCommand {

  public const NAME = 'quant:tome:deploy';

  public function __construct(
    #[Autowire(service: 'quant_tome.deploy_batch')]
    private readonly QuantTomeBatch $batch,
    #[Autowire(service: 'request_stack')]
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * Queues the Tome build, then runs the seed queue.
   */
  public function __invoke(
    InputInterface $input,
    OutputInterface $output,
    #[Option('Number of worker processes.')]
    int $threads = 5,
  ): int {
    $io = new SymfonyStyle($input, $output);
    // Resolve the domain before checkConfig() reads the API settings,
    // otherwise the connection test and the whole deploy target the base
    // project rather than this domain's.
    $domainId = CliDomainContext::initialize();

    $io->writeln('Preparing Tome output for Quant...');
    if ($domainId) {
      $io->writeln(sprintf('Active domain: %s. Target project: %s.', $domainId, CliDomainContext::getActiveProject()));
    }

    if (!$this->batch->checkConfig()) {
      $io->error('Cannot connect to the Quant API. Please check the Quant configuration.');
      return Command::FAILURE;
    }
    if (!$this->batch->checkBuild()) {
      $io->error('No Tome static build is available. Please run "dr tome:static".');
      return Command::FAILURE;
    }

    // The dr console has no backend batch runner, so run the batch here.
    batch_set($this->batch->getBatch()->toArray());
    $batch = &batch_get();
    $batch['progressive'] = FALSE;
    $this->ensureRoute();
    batch_process();

    // Process the queue after the batch has collected it.
    return (new RunQueueCommand())($input, $output, $threads);
  }

  /**
   * Gives the dr request a route, which batch_process() needs for its URL.
   */
  private function ensureRoute(): void {
    $request = $this->requestStack->getCurrentRequest();
    if ($request && !$request->attributes->has(RouteObjectInterface::ROUTE_OBJECT)) {
      $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('<none>'));
      $request->attributes->set(RouteObjectInterface::ROUTE_NAME, '<none>');
    }
  }

}
