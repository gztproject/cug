<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Http\LoginLink\LoginLinkHandlerInterface;

/** The way in when the identity provider is down, local login is off, or a password is forgotten. */
#[AsCommand('app:user:login-link', 'Prints a link that signs a user in once, whatever the sign-in settings are')]
final readonly class LoginLinkCommand
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
        #[Autowire(service: 'security.authenticator.login_link_handler.main')]
        private LoginLinkHandlerInterface $loginLinks,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Email address of the user')] string $email,
        #[Option('Also make them an administrator, and active if they were disabled')] bool $makeAdmin = false,
    ): int {
        $users = $this->users->findBy(['email' => mb_strtolower(trim($email))], ['admin' => 'DESC', 'createdAt' => 'ASC']);
        if ([] === $users) {
            $io->error('Nobody has this address. To make a new administrator, use app:user:create-admin.');

            return Command::FAILURE;
        }

        $user = $users[0];
        if (\count($users) > 1) {
            $io->note(\sprintf('%d users have this address. This link is for %s, made on %s.', \count($users), $user->getName(), $user->getCreatedAt()->format('Y-m-d')));
        }
        if ($makeAdmin) {
            $user->setAdmin(true)->setActive(true);
            $this->entityManager->flush();
        }

        $link = $this->loginLinks->createLoginLink($user);
        $io->writeln($link->getUrl());
        $io->newLine();
        $io->writeln(\sprintf('Works once, until %s UTC. Anyone who has it can sign in as %s.', $link->getExpiresAt()->format('H:i'), $user->getName()));

        return Command::SUCCESS;
    }
}
