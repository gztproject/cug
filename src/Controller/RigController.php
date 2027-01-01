<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Attachment;
use App\Entity\Patch;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\Venue;
use App\Patch\PatchManager;
use App\Repository\PatchRepository;
use App\Repository\PerformanceRepository;
use App\Rig\RigComparison;
use App\Rig\RigFiles;
use App\Security\Permission;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class RigController extends AppController
{
    public function __construct(
        private readonly RigFiles $rigs,
        private readonly PatchManager $manager,
        private readonly PatchRepository $patches,
        private readonly PerformanceRepository $performances,
    ) {
    }

    /** Whether a drawing and a patch say the same about every light. */
    #[Route('/files/{id:attachment}/patch', name: 'app_rig_patch', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'attachment', statusCode: 404)]
    public function compare(Attachment $attachment, #[MapQueryParameter] ?string $patch = null): Response
    {
        $rig = $this->rigs->open($attachment->getLatestRevision()) ?? throw $this->createNotFoundException();
        $patches = $this->patchesFor($attachment);
        $chosen = null === $patch ? $patches[0] ?? null : array_find($patches, static fn (Patch $one): bool => $one->getId()->toRfc4122() === $patch) ?? throw $this->createNotFoundException();
        $heads = null === $chosen ? null : $this->manager->read($chosen->getLatestRevision())->heads;

        return $this->render('attachment/rig_patch.html.twig', [
            'attachment' => $attachment,
            'refused' => \is_string($rig) ? $rig : null,
            'patches' => $patches,
            'chosen' => $chosen,
            'unreadable' => null !== $chosen && null === $heads,
            'comparison' => \is_string($rig) || null === $heads ? null : RigComparison::of($rig, $heads),
        ]);
    }

    /** @return list<Patch> of the venue, or of all venues that a show plays in */
    private function patchesFor(Attachment $attachment): array
    {
        $target = $attachment->getTarget();
        $user = $this->currentUser();
        $venues = match (true) {
            $target instanceof Venue => [$target],
            $target instanceof Space => [$target->getVenue()],
            $target instanceof Performance => array_filter([$target->getVenue()]),
            $target instanceof Show => array_filter(array_map(static fn (Performance $performance): ?Venue => $performance->getVenue(), $this->performances->findOfShow($target, $user))),
        };
        $patches = [];
        foreach ($venues as $venue) {
            foreach ($this->patches->findAtVenue($venue, $user) as $patch) {
                $patches[$patch->getId()->toRfc4122()] = $patch;
            }
        }

        return array_values($patches);
    }
}
