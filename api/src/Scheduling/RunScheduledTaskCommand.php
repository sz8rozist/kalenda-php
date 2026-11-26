<?php

declare(strict_types=1);

namespace App\Scheduling;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:schedule:run', description: 'Egy ütemezett feladat azonnali futtatása (all = mind).')]
final class RunScheduledTaskCommand extends Command
{
    public function __construct(private readonly ScheduledTasks $tasks)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('task', InputArgument::REQUIRED, 'A feladat neve: all, ' . implode(', ', ScheduledTasks::NAMES));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = (string) $input->getArgument('task');
        $names = $name === 'all' ? ScheduledTasks::NAMES : [$name];
        foreach ($names as $n) {
            try {
                $output->writeln(sprintf('%s: %d', $n, $this->tasks->run($n)));
            } catch (\InvalidArgumentException $e) {
                $output->writeln('<error>' . $e->getMessage() . '</error>');

                return Command::INVALID;
            }
        }

        return Command::SUCCESS;
    }
}
