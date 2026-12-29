<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use App\Entity\User;
use App\Repository\UserRepository;
use Drenso\OidcBundle\Exception\OidcConfigurationResolveException;
use Drenso\OidcBundle\Exception\OidcException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Uid\Uuid;

/**
 * Asks the identity provider again about somebody who stays signed in, and gives them what their groups say now.
 *
 * A provider gives a new refresh token with every answer and takes the old one back. A page asks for several
 * things at once, and all of them come with the old one. So the first asks, and the others get its answer for a
 * minute.
 */
final readonly class Renewal
{
    /** How long the answer to an old token is still given. Symfony's own "remember me" uses the same. */
    private const int ANSWERS_AGAIN_FOR = 60;
    /** The library's words for "nobody answered". RenewalTest holds it to them. */
    public const string NOT_CONNECTED = 'Curl error: ';

    public function __construct(
        private OidcIdentityReader $identities,
        private OidcUserSynchronizer $synchronizer,
        private UserRepository $users,
        private KeptSignIn $kept,
        private LockFactory $locks,
        #[Autowire(service: 'cache.kept_sign_in')]
        private CacheItemPoolInterface $answers,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array{user: string, token: string} $kept as KeptSignIn::read() gave it
     *
     * @throws RenewalRefused      they may not come in any more: the cookie is of no use
     * @throws ProviderUnreachable nobody answered
     */
    public function renew(Request $request, array $kept): User
    {
        $name = hash('sha256', $kept['token']);
        $lock = $this->locks->createLock('kept-sign-in-'.$name, 60);
        $lock->acquire(true);
        try {
            $answer = $this->answers->getItem('kept.'.$name);
            $earlier = $answer->get();
            if ($answer->isHit() && \is_array($earlier) && $kept['user'] === ($earlier[0] ?? null) && \is_string($earlier[1] ?? null)) {
                $user = $this->expected($kept['user']);
                $this->kept->keep($request, $this->kept->cookie($request, $earlier[1]));

                return $user;
            }

            $expected = $this->expected($kept['user']);
            $identity = $this->ask($kept['token']);
            if ($identity->issuer !== $expected->getOidcIssuer() || $identity->subject !== $expected->getOidcSubject()) {
                throw new RenewalRefused('The provider answered about somebody else.');
            }
            // The account exists and is theirs, so this makes no new one.
            $user = $this->synchronizer->synchronize($identity) ?? throw new RenewalRefused('None of their groups gives access any more.');
            $cookie = $this->kept->seal($request, $user, $identity->refreshToken ?? $kept['token']) ?? throw new RenewalRefused('The new token doesn\'t fit a cookie.');
            // Sealed, so that what lies in the cache is of no more use than the cookie itself.
            $this->answers->save($answer->set([$kept['user'], $cookie->getValue()])->expiresAfter(self::ANSWERS_AGAIN_FOR));
            $this->kept->keep($request, $cookie);

            return $user;
        } finally {
            $lock->release();
        }
    }

    /** The account that the cookie was made for, as long as it is still one of the provider's. */
    private function expected(string $id): User
    {
        $user = Uuid::isValid($id) ? $this->users->find(Uuid::fromString($id)) : null;

        return $user instanceof User && $user->isLinkedToOidc() ? $user : throw new RenewalRefused('The account is gone, or no longer linked.');
    }

    private function ask(#[\SensitiveParameter] string $refreshToken): OidcIdentity
    {
        try {
            return $this->identities->refresh($refreshToken);
        } catch (OidcConfigurationResolveException $exception) {
            throw new ProviderUnreachable($exception->getMessage(), previous: $exception);
        } catch (AuthenticationException|OidcException|\UnexpectedValueException $exception) {
            if (str_starts_with($exception->getMessage(), self::NOT_CONNECTED)) {
                throw new ProviderUnreachable($exception->getMessage(), previous: $exception);
            }
            $this->logger->info('The identity provider no longer renews a sign-in: {reason}', ['reason' => $exception->getMessage()]);

            throw new RenewalRefused($exception->getMessage(), previous: $exception);
        } catch (\TypeError|\JsonException $exception) {
            // An answer that isn't one, such as the page of a proxy while the provider restarts.
            throw new ProviderUnreachable('The provider\'s answer could not be read.', previous: $exception);
        }
    }
}
