<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\MailSender;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\LoginLink\LoginLinkHandlerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * For whoever forgot their password: a link by mail that signs them in once, after which they choose a new one
 * without the old one.
 *
 * Whoever reads their mail could always get in this way, through the administrator and the console. This only
 * saves both of them the trouble.
 */
final readonly class ForgottenPassword
{
    /** Session key: until when a new password can be chosen without the old one. */
    private const string CHOOSES_UNTIL = 'password_without_the_old_one';
    private const int CHOOSES_FOR = 1800;

    public function __construct(
        private UserRepository $users,
        private MailSender $mail,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
        #[Autowire(service: 'security.authenticator.login_link_handler.main')]
        private LoginLinkHandlerInterface $loginLinks,
        #[Target('login_link.limiter')]
        private RateLimiterFactoryInterface $limiter,
        #[Autowire('%env(DEFAULT_URI)%')]
        private string $site,
        #[Autowire('%kernel.default_locale%')]
        private string $defaultLocale,
    ) {
    }

    /** Sends nothing, and says nothing, if nobody with a password has this address, or it was asked for too often. */
    public function send(string $email): void
    {
        $email = mb_strtolower(trim($email));
        if ('' === $email || mb_strlen($email) > 180 || !$this->limiter->create(hash('sha256', $email))->consume()->isAccepted()) {
            return;
        }
        $user = $this->users->findLocalByEmail($email);
        if (null === $user || !$user->isActive()) {
            return;
        }

        $link = $this->loginLinks->createLoginLink($user);
        // On the site's own address, never the one that the request named: whoever asks could name their own
        // there, and the letter would lead the person to it with the link.
        $address = rtrim($this->site, '/').parse_url($link->getUrl(), \PHP_URL_PATH).'?'.parse_url($link->getUrl(), \PHP_URL_QUERY);
        $locale = $user->getLocale() ?? $this->defaultLocale;
        $this->mail->send(new TemplatedEmail()
            ->to(new Address($user->getEmail(), $user->getName()))
            ->subject($this->translator->trans('login.link_mail_subject', locale: $locale))
            ->locale($locale)
            ->textTemplate('mail/login_link.txt.twig')
            ->context(['link' => $address, 'minutes' => max(1, intdiv($link->getExpiresAt()->getTimestamp() - $this->clock->now()->getTimestamp() + 30, 60))]));
    }

    /** Whoever came in with a link read the mail of the account, which is what a new password takes. */
    #[AsEventListener]
    public function afterTheLink(LoginSuccessEvent $event): void
    {
        $request = $event->getRequest();
        $user = $event->getUser();
        if ('app_login_link' !== $request->attributes->get('_route') || !$user instanceof User || null === $user->getPassword()) {
            return;
        }
        $request->getSession()->set(self::CHOOSES_UNTIL, $this->clock->now()->getTimestamp() + self::CHOOSES_FOR);
        $event->setResponse(new RedirectResponse($this->urls->generate('app_account', ['_fragment' => 'password'])));
    }

    public function mayChoose(SessionInterface $session): bool
    {
        $until = $session->get(self::CHOOSES_UNTIL);

        return \is_int($until) && $until >= $this->clock->now()->getTimestamp();
    }

    public function chosen(SessionInterface $session): void
    {
        $session->remove(self::CHOOSES_UNTIL);
    }

    /** Tells the address that an account had until now. Whoever took an account over would change it first. */
    public function addressChanged(User $user, string $before): void
    {
        if ('' === $before || $before === $user->getEmail()) {
            return;
        }
        $locale = $user->getLocale() ?? $this->defaultLocale;
        $this->mail->send(new TemplatedEmail()
            ->to(new Address($before, $user->getName()))
            ->subject($this->translator->trans('account.email_changed_subject', locale: $locale))
            ->locale($locale)
            ->textTemplate('mail/email_changed.txt.twig')
            // Not "email": the letter keeps that name for itself.
            ->context(['address' => $user->getEmail(), 'site' => rtrim($this->site, '/')]));
    }
}
