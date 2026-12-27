<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Idea;
use App\Form\IdeaType;
use App\Service\MailSender;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Mime\Address;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/** "I have an idea", from the bottom of every page. */
final class IdeaController extends AppController
{
    #[Route('/ideas/new', name: 'app_idea_new', methods: ['GET', 'POST'])]
    public function __invoke(
        Request $request,
        EntityManagerInterface $entityManager,
        ClockInterface $clock,
        MailSender $mail,
        TranslatorInterface $translator,
        #[Target('idea.limiter')]
        RateLimiterFactoryInterface $limiter,
        #[Autowire('%env(IDEAS_TO)%')]
        string $recipient,
        #[MapQueryParameter]
        string $page = '',
    ): Response {
        $user = $this->currentUser();
        // Only an address of this site, and without a query: that could be somebody's name.
        $page = 1 === preg_match('~^/(?!/)[^?#\s]{0,254}$~', $page) ? $page : null;
        $idea = new Idea($page, $clock->now(), $user);
        $form = $this->createForm(IdeaType::class, $idea)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if (!$limiter->create($user->getUserIdentifier())->consume()->isAccepted()) {
                throw new TooManyRequestsHttpException();
            }
            $entityManager->persist($idea);
            $entityManager->flush();
            if ('' !== $recipient) {
                $mail->send(new TemplatedEmail()
                    ->to(Address::create($recipient))
                    ->replyTo(new Address($user->getEmail(), $user->getName()))
                    ->subject($translator->trans('idea.mail_subject', ['name' => $user->getName()]))
                    ->textTemplate('mail/idea.txt.twig')
                    ->context(['idea' => $idea]));
            }
            $this->addFlash('success', 'idea.sent');

            return $this->redirect($page ?? $this->generateUrl('app_home'), Response::HTTP_SEE_OTHER);
        }

        return $this->render('idea/new.html.twig', ['form' => $form, 'page' => $page]);
    }
}
