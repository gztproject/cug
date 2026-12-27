<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Form\MailCheckType;
use App\Security\AdminView;
use App\Service\MailCheck;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Mime\Address;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** A test letter for administrators of the site, with what the mail server said about it. */
final class MailCheckController extends AppController
{
    /** The result waits here for the page after the redirect, and is shown once. */
    private const string RESULT = 'mail_check';

    #[Route('/admin/mail', name: 'app_admin_mail', methods: ['GET', 'POST'])]
    #[IsGranted(AdminView::ATTRIBUTE)]
    public function __invoke(
        Request $request,
        MailCheck $check,
        TranslatorInterface $translator,
        #[Target('mail_check.limiter')]
        RateLimiterFactoryInterface $limiter,
    ): Response {
        $problem = $check->findProblemInSettings();
        if (null !== $problem) {
            return $this->render('admin/mail.html.twig', ['problem' => $problem]);
        }

        $user = $this->currentUser();
        $form = $this->createForm(MailCheckType::class, ['to' => $user->getEmail()])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if (!$limiter->create($user->getUserIdentifier())->consume()->isAccepted()) {
                throw new TooManyRequestsHttpException();
            }
            $to = $form->getData()['to'];
            $result = $check->send(new TemplatedEmail()
                ->to($to)
                ->replyTo(new Address($user->getEmail(), $user->getName()))
                ->subject($translator->trans('mail_check.mail_subject'))
                ->textTemplate('mail/check.txt.twig'));
            $request->getSession()->set(self::RESULT, ['to' => $to, ...$result]);

            return $this->redirectToRoute('app_admin_mail', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/mail.html.twig', [
            'problem' => null,
            'form' => $form,
            'settings' => $check->describeSettings(),
            'result' => $request->getSession()->remove(self::RESULT),
        ]);
    }
}
