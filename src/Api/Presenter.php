<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Api;

use App\Entity\Attachment;
use App\Entity\ContactLink;
use App\Entity\Patch;
use App\Entity\PatchRevision;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Security\Permission;
use App\Stage\Bar;
use Symfony\Bundle\SecurityBundle\Security;

/** What each record looks like to an app. config/openapi.yaml describes the same, and the tests compare the two. */
final readonly class Presenter
{
    public function __construct(private Security $security)
    {
    }

    /** @return array<string, mixed> */
    public function venueInList(Venue $venue): array
    {
        return [
            'id' => $venue->getId()->toRfc4122(),
            'name' => $venue->getName(),
            'city' => $venue->getCity(),
            'country' => $venue->getCountry(),
            'latitude' => $venue->getLatitude(),
            'longitude' => $venue->getLongitude(),
            'visibility' => $venue->getVisibility()->value,
            'last_checked_at' => self::time($venue->getLastCheckedAt()),
            'updated_at' => self::time($venue->getUpdatedAt()),
            'archived_at' => self::time($venue->getArchivedAt()),
        ];
    }

    /**
     * @param list<ContactLink> $contacts
     * @param list<Patch>       $patches
     * @param list<Performance> $performances
     * @param list<Attachment>  $attachments
     *
     * @return array<string, mixed>
     */
    public function venue(Venue $venue, array $contacts, array $patches, array $performances, array $attachments): array
    {
        return [
            ...$this->venueInList($venue),
            'address' => $venue->getAddress(),
            'postal_code' => $venue->getPostalCode(),
            'website' => $venue->getWebsite(),
            'access' => $venue->getAccess(),
            'remarks' => $venue->getRemarks(),
            'owned_by' => $venue->getOwningCrew()?->getName(),
            'last_checked_by' => $venue->getLastCheckedBy()?->getName(),
            'can_publish' => !$venue->isArchived() && $this->security->isGranted(Permission::CONTRIBUTE, $venue),
            'spaces' => array_map($this->space(...), $venue->getActiveSpaces()),
            'contacts' => array_map($this->contact(...), $contacts),
            'patches' => array_map($this->patchInList(...), $patches),
            'performances' => array_map($this->performance(...), $performances),
            'attachments' => array_map($this->attachment(...), $attachments),
        ];
    }

    /** @return array<string, mixed> */
    public function patchInList(Patch $patch): array
    {
        return [
            'id' => $patch->getId()->toRfc4122(),
            'name' => $patch->getName(),
            'space_id' => $patch->getSpace()->getId()->toRfc4122(),
            'external_id' => $patch->getExternalId(),
            'visibility' => $patch->getVisibility()->value,
            'can_publish' => !$patch->isArchived() && $this->security->isGranted(Permission::EDIT, $patch),
            'archived_at' => self::time($patch->getArchivedAt()),
            'newest_revision' => $this->revision($patch->getLatestRevision()),
        ];
    }

    /** @return array<string, mixed> */
    public function patch(Patch $patch): array
    {
        $venue = $patch->getVenue();

        return [
            ...$this->patchInList($patch),
            'venue' => ['id' => $venue->getId()->toRfc4122(), 'name' => $venue->getName(), 'city' => $venue->getCity()],
            'revisions' => array_map($this->revision(...), array_values($patch->getRevisions()->toArray())),
        ];
    }

    /** @return array<string, mixed> */
    public function revision(PatchRevision $revision): array
    {
        return [
            'number' => $revision->getNumber(),
            'sha256' => $revision->getSha256(),
            'size' => $revision->getSize(),
            'note' => $revision->getNote(),
            'author' => $revision->getCreatedBy()?->getName(),
            'created_at' => self::time($revision->getCreatedAt()),
            'format_version' => $revision->getFormatVersion(),
            'head_count' => $revision->getHeadCount(),
            'universes' => $revision->getUniverses(),
        ];
    }

    /** @return array<string, mixed> */
    public function showInList(Show $show): array
    {
        return [
            'id' => $show->getId()->toRfc4122(),
            'title' => $show->getTitle(),
            'company' => $show->getCompany(),
            'status' => $show->getStatus()->value,
            'visibility' => $show->getVisibility()->value,
            'updated_at' => self::time($show->getUpdatedAt()),
            'archived_at' => self::time($show->getArchivedAt()),
        ];
    }

    /**
     * @param list<ContactLink> $contacts
     * @param list<Performance> $performances
     * @param list<Attachment>  $attachments
     *
     * @return array<string, mixed>
     */
    public function show(Show $show, array $contacts, array $performances, array $attachments): array
    {
        return [
            ...$this->showInList($show),
            'one_off' => $show->isOneOff(),
            'description' => $show->getDescription(),
            'remarks' => $show->getRemarks(),
            'contacts' => array_map($this->contact(...), $contacts),
            'performances' => array_map($this->performance(...), $performances),
            'attachments' => array_map($this->attachment(...), $attachments),
        ];
    }

    /** @return array<string, mixed> */
    public function user(User $user): array
    {
        return [
            'id' => $user->getId()->toRfc4122(),
            'name' => $user->getName(),
            'email' => $user->getEmail(),
            'is_admin' => $user->isAdmin(),
        ];
    }

    public static function time(?\DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /** @return array<string, mixed> */
    private function space(Space $space): array
    {
        return [
            'id' => $space->getId()->toRfc4122(),
            'name' => $space->getName(),
            'stage_width' => self::metres($space->getStageWidth()),
            'stage_depth' => self::metres($space->getStageDepth()),
            'stage_height' => self::metres($space->getStageHeight()),
            'capacity' => $space->getCapacity(),
            'power' => $space->getPower(),
            'dmx_points' => $space->getDmxPoints(),
            'rigging' => $space->getRigging(),
            'remarks' => $space->getRemarks(),
            'bars' => array_map(static fn (Bar $bar): array => $bar->toMetres(), $space->getBars()),
        ];
    }

    /** @return array<string, mixed> */
    private function contact(ContactLink $link): array
    {
        $contact = $link->getContact() ?? throw new \LogicException('A stored link has a contact.');

        return [
            'id' => $contact->getId()->toRfc4122(),
            'role' => $link->getRole(),
            'name' => $contact->getName(),
            'organisation' => $contact->getOrganisation(),
            'phone' => $contact->getPhone(),
            'email' => $contact->getEmail(),
            'remarks' => $contact->getRemarks(),
        ];
    }

    /** @return array<string, mixed> */
    public function performance(Performance $performance): array
    {
        $venue = $performance->getVenue();
        $show = $performance->getShow();
        $used = $performance->getPatchRevision();

        return [
            'id' => $performance->getId()->toRfc4122(),
            'show' => ['id' => $show->getId()->toRfc4122(), 'title' => $show->getTitle(), 'one_off' => $show->isOneOff()],
            'venue' => null === $venue ? null : ['id' => $venue->getId()->toRfc4122(), 'name' => $venue->getName(), 'city' => $venue->getCity()],
            'space_id' => $performance->getSpace()?->getId()->toRfc4122(),
            'place' => null === $venue ? ['name' => $performance->getPlaceName(), 'address' => $performance->getPlaceAddress()] : null,
            'starts_on' => $performance->getStartsOn()?->format('Y-m-d'),
            'ends_on' => $performance->getEndsOn()?->format('Y-m-d'),
            'status' => $performance->getStatus()->value,
            'notes' => $performance->getNotes(),
            'problems' => $performance->getProblems(),
            'patch' => null !== $used && $this->security->isGranted(Permission::VIEW, $used->getPatch())
                ? ['id' => $used->getPatch()->getId()->toRfc4122(), 'name' => $used->getPatch()->getName(), 'revision' => $used->getNumber()]
                : null,
        ];
    }

    /** @return array<string, mixed> */
    private function attachment(Attachment $attachment): array
    {
        $newest = $attachment->getLatestRevision();

        return [
            'id' => $attachment->getId()->toRfc4122(),
            'kind' => $attachment->getKind()->value,
            'title' => $attachment->getTitle(),
            'filename' => $newest->getOriginalFilename(),
            'mime_type' => $newest->getMimeType(),
            'size' => $newest->getSize(),
            'sha256' => $newest->getSha256(),
            'revision' => $newest->getNumber(),
            'created_at' => self::time($newest->getCreatedAt()),
        ];
    }

    private static function metres(?string $length): ?float
    {
        return null === $length ? null : (float) $length;
    }
}
