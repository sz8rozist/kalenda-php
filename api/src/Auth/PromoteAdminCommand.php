<?php

declare(strict_types=1);

namespace App\Auth;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Platform-admin jogot ad egy meglévő felhasználónak (előbb regisztráljon a felületen): `app:admin:promote email@pelda.hu`. */
#[AsCommand(name: 'app:admin:promote', description: 'Platform-admin jog adása (vagy elvétele a --revoke kapcsolóval) egy meglévő felhasználónak.')]
final class PromoteAdminCommand extends Command
{
    public function __construct(private readonly UserRepository $users, private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'A felhasználó e-mail-címe');
        $this->addOption('revoke', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE, 'Az admin jog elvétele');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        $user = $this->users->findOneByEmail($email);
        if ($user === null) {
            $output->writeln(sprintf('<error>Nincs ilyen felhasználó: %s (előbb regisztrálj a felületen).</error>', $email));

            return Command::FAILURE;
        }
        $revoke = (bool) $input->getOption('revoke');
        $user->setIsAdmin(!$revoke);
        $this->em->flush();
        $output->writeln(sprintf('%s: admin jog %s.', $email, $revoke ? 'elvéve' : 'megadva'));

        return Command::SUCCESS;
    }
}
