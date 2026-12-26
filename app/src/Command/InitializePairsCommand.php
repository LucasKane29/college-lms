<?php

namespace App\Command;

use App\Entity\Pair;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:schedule:initialize-pairs', description: 'Initialize v0 time slots only when no pairs are configured.')]
final class InitializePairsCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $manager) { parent::__construct(); }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->manager->getRepository(Pair::class)->count([])) {
            $output->writeln('Existing pair settings retained.');
            return Command::SUCCESS;
        }
        foreach ([['08:30', '09:50'], ['10:05', '11:25'], ['11:40', '13:00'], ['13:30', '14:50']] as $index => [$start, $end]) {
            $pair = (new Pair())->setNumber($index + 1)->setWeekdayStart(new \DateTimeImmutable('1970-01-01 '.$start))->setWeekdayEnd(new \DateTimeImmutable('1970-01-01 '.$end))
                ->setWeekendStart(new \DateTimeImmutable('1970-01-01 '.$start))->setWeekendEnd(new \DateTimeImmutable('1970-01-01 '.$end));
            $this->manager->persist($pair);
        }
        $this->manager->flush();
        $output->writeln('Initialized four v0 time slots.');
        return Command::SUCCESS;
    }
}
