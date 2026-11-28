<?php

namespace Pantono\Core\CommandLine\Command;

use Pantono\Core\Security\RateLimit\ClockInterface;
use Pantono\Core\Security\RateLimit\RateLimitStoreInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class PruneRateLimitsCommand extends Command
{
    public function __construct(private readonly RateLimitStoreInterface $store, private readonly ClockInterface $clock)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('security:prune-rate-limits');
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('Removed %d rate limit windows.', $this->store->prune($this->clock->now())));
        return Command::SUCCESS;
    }
}