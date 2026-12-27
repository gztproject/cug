<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Command;

use App\Entity\Crew;
use App\Entity\CrewMembership;
use App\Entity\User;
use App\Enum\CrewRole;
use App\Form\PasswordRules;
use App\Repository\CrewRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand('app:user:create-admin', 'Creates an administrator with a local password, and the first crew if there is none')]
final readonly class CreateAdminCommand
{
    public function __construct(
        private UserRepository $users,
        private CrewRepository $crews,
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hasher,
        private ValidatorInterface $validator,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $email = $io->ask('Email address, used to sign in', null, $this->rule([new NotBlank(), new Email(), new Length(max: 180)]));
        \assert(\is_string($email));
        if (null !== $this->users->findLocalByEmail($email)) {
            $io->error('There is already a local account with this address. To get into it, use app:user:login-link.');

            return Command::FAILURE;
        }

        $name = $io->ask('Name', null, $this->rule([new NotBlank(), new Length(max: 120)]));
        // Asked for, and not an option, so that it stays out of the shell history.
        $password = $io->askHidden(\sprintf('Password (at least %d characters)', PasswordRules::MIN_LENGTH), $this->rule(PasswordRules::constraints()));
        \assert(\is_string($name) && \is_string($password));
        if ($io->askHidden('The same password again') !== $password) {
            $io->error('The two passwords differ. Nothing was created.');

            return Command::FAILURE;
        }

        $user = new User()->setName($name)->setEmail($email)->setAdmin(true);
        $user->setPasswordHash($this->hasher->hashPassword($user, $password));
        $this->entityManager->persist($user);

        if (0 === $this->crews->count()) {
            $crewName = $io->ask('Name of your crew', 'Ekipa', $this->rule([new NotBlank(), new Length(max: 60)]));
            \assert(\is_string($crewName));
            $crew = new Crew()->setName($crewName);
            $crew->setSlug(new AsciiSlugger()->slug($crewName)->lower()->toString() ?: 'crew');
            $this->entityManager->persist($crew);
            $io->note(\sprintf('In OIDC_ROLE_MAP this crew is called "%s".', $crew->getSlug()));
        } else {
            // Everybody belongs to a crew, administrators too.
            $slug = $io->choice('Which crew are they in?', array_map(static fn (Crew $crew): string => $crew->getSlug(), $this->crews->findBy([], ['slug' => 'ASC'])));
            $crew = $this->crews->findOneBy(['slug' => $slug]) ?? throw new \LogicException('One of the choices.');
        }
        CrewMembership::of($user, $crew, CrewRole::Administrator);

        $this->entityManager->flush();
        $io->success(\sprintf('Created the administrator %s.', $user->getEmail()));

        return Command::SUCCESS;
    }

    /** @param list<Constraint> $constraints */
    private function rule(array $constraints): \Closure
    {
        return function (?string $value) use ($constraints): string {
            $violations = $this->validator->validate($value ?? '', $constraints);
            if (\count($violations) > 0) {
                throw new \RuntimeException((string) $violations->get(0)->getMessage());
            }

            return $value ?? '';
        };
    }
}
