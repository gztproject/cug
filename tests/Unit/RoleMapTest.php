<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Enum\CrewRole;
use App\Security\Oidc\RoleMap;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RoleMapTest extends TestCase
{
    private const string MAP = 'admins=admin, north crew=editor@north,north-guests=viewer@north,south=viewer@south,staff=member';

    public function testNoMappedGroupMeansNoAccess(): void
    {
        self::assertNull(RoleMap::parse(self::MAP)->resolve(['somebody else', 'Admins']));
        self::assertNull(RoleMap::parse(self::MAP)->resolve([]));
        self::assertNull(RoleMap::parse('')->resolve(['admins']));
    }

    public function testGroupsAddUp(): void
    {
        $access = RoleMap::parse(self::MAP)->resolve(['admins', 'south', 'north crew', 'unknown']);

        self::assertNotNull($access);
        self::assertTrue($access->admin);
        self::assertSame(['north' => CrewRole::Editor, 'south' => CrewRole::Viewer], $access->crewRoles);
    }

    /** @param list<string> $groups */
    #[TestWith([['north crew', 'north-guests']])]
    #[TestWith([['north-guests', 'north crew']])]
    public function testTheStrongerRoleWins(array $groups): void
    {
        self::assertSame(['north' => CrewRole::Editor], RoleMap::parse(self::MAP)->resolve($groups)?->crewRoles);
        self::assertSame(['a' => CrewRole::Editor], RoleMap::parse('x=viewer@a,y=editor@a,z=viewer@a')->resolve(['x', 'y', 'z'])?->crewRoles);
    }

    public function testMemberOnlyGetsIn(): void
    {
        $access = RoleMap::parse(self::MAP)->resolve(['staff']);

        self::assertNotNull($access);
        self::assertFalse($access->admin);
        self::assertSame([], $access->crewRoles);
    }

    public function testGroupNamesMayContainAnEqualsSign(): void
    {
        self::assertTrue(RoleMap::parse('cn=admins=admin')->resolve(['cn=admins'])?->admin);
    }

    #[TestWith(['admins'])]
    #[TestWith(['=admin'])]
    #[TestWith(['admins=boss'])]
    #[TestWith(['north=editor'])]
    #[TestWith(['north=editor@'])]
    #[TestWith(['north=editor@North'])]
    #[TestWith(['north=admin@north'])]
    #[TestWith(["admins=admin\n"."x"])]
    public function testMistakesAreNotGuessedAt(string $map): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RoleMap::parse($map);
    }
}
