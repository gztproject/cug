<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Attachment;
use App\Entity\Contact;
use App\Entity\Crew;
use App\Entity\CrewMembership;
use App\Entity\Scope;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Security\ScopePolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Who may see, change and delete what. The table in docs/decisions.md says the same. */
final class ScopePolicyTest extends TestCase
{
    private const string OWNER = 'owner';

    /** @return iterable<string, array{string, string, bool, bool, bool}> scope, user, view, edit, delete */
    public static function rules(): iterable
    {
        yield 'crew, shared: its editor' => ['crew+everyone', 'editor', true, true, false];
        yield 'crew, shared: its viewer' => ['crew+everyone', 'viewer', true, false, false];
        yield 'crew, shared: another crew' => ['crew+everyone', 'stranger', true, false, false];
        yield 'crew, shared: admin' => ['crew+everyone', 'admin', true, false, true];

        yield 'crew only: its editor' => ['crew', 'editor', true, true, false];
        yield 'crew only: its viewer' => ['crew', 'viewer', true, false, false];
        yield 'crew only: another crew' => ['crew', 'stranger', false, false, false];
        yield 'crew only: admin outside the crew' => ['crew', 'admin', false, false, false];
        yield 'crew only: owner who has left the crew' => ['crew', self::OWNER, false, false, false];

        yield 'only me: owner' => ['owner', self::OWNER, true, true, true];
        yield 'only me: anybody else' => ['owner', 'editor', false, false, false];
        yield 'only me: admin' => ['owner', 'admin', false, false, false];

        yield 'mine, shared: owner without a crew to edit for' => ['owner+everyone', self::OWNER, true, false, false];
        yield 'mine, shared: anybody else' => ['owner+everyone', 'editor', true, false, false];
        yield 'mine, shared: admin' => ['owner+everyone', 'admin', true, false, true];
    }

    #[DataProvider('rules')]
    public function testRules(string $scope, string $who, bool $view, bool $edit, bool $delete): void
    {
        $north = new Crew()->setName('North')->setSlug('north');
        $south = new Crew()->setName('South')->setSlug('south');
        $users = [
            self::OWNER => new User(),
            'editor' => self::member($north, CrewRole::Editor),
            'viewer' => self::member($north, CrewRole::Viewer),
            'stranger' => self::member($south, CrewRole::Editor),
            'admin' => new User()->setAdmin(true),
        ];
        $venue = new Venue($users[self::OWNER], new Scope(str_starts_with($scope, 'crew') ? $north : null, str_ends_with($scope, '+everyone')));
        $policy = new ScopePolicy();

        self::assertSame($view, $policy->canView($venue, $users[$who]), 'view');
        self::assertSame($edit, $policy->canEdit($venue, $users[$who]), 'edit');
        self::assertSame($delete, $policy->canDelete($venue, $users[$who]), 'delete');
    }

    /** Personal data: a crew without an administrator among its members has to be able to delete it. */
    public function testWhoeverMayChangeAContactMayDeleteIt(): void
    {
        $north = new Crew()->setName('North')->setSlug('north');
        $south = new Crew()->setName('South')->setSlug('south');
        $contact = new Contact(new User(), new Scope($north, true));
        $policy = new ScopePolicy();

        self::assertTrue($policy->canDelete($contact, self::member($north, CrewRole::Editor)));
        self::assertTrue($policy->canDelete($contact, new User()->setAdmin(true)));
        self::assertFalse($policy->canDelete($contact, self::member($north, CrewRole::Viewer)));
        self::assertFalse($policy->canDelete($contact, self::member($south, CrewRole::Editor)));
    }

    public function testAnEditorKeepsTheirOwnSharedRecord(): void
    {
        $editor = self::member(new Crew()->setName('North')->setSlug('north'), CrewRole::Editor);

        self::assertTrue(new ScopePolicy()->canEdit(new Venue($editor, new Scope(null, true)), $editor));
    }

    public function testAFileIsNeverSeenWithoutItsVenue(): void
    {
        $north = new Crew()->setName('North')->setSlug('north');
        $south = new Crew()->setName('South')->setSlug('south');
        $editor = self::member($north, CrewRole::Editor);
        $stranger = self::member($south, CrewRole::Editor);
        $private = new Venue($editor, new Scope($north));
        $policy = new ScopePolicy();

        self::assertFalse($policy->canView(new Attachment($private, $editor, new Scope($north, true)), $stranger));
        self::assertFalse($policy->canEdit(new Attachment($private, $stranger, new Scope($south)), $stranger));
        self::assertTrue($policy->canView(new Attachment($private, $editor, new Scope($north)), $editor));
    }

    private static function member(Crew $crew, CrewRole $role): User
    {
        $user = new User();
        CrewMembership::of($user, $crew, $role);

        return $user;
    }
}
