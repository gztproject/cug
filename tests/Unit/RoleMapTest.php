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
    private const string MAP = 'skrbniki=admin, ekipa sever=editor@sever,gostje-sever=viewer@sever,jug=viewer@jug,osebje=member';

    public function testNoMappedGroupMeansNoAccess(): void
    {
        self::assertNull(RoleMap::parse(self::MAP)->resolve(['nekdo drug', 'Skrbniki']));
        self::assertNull(RoleMap::parse(self::MAP)->resolve([]));
        self::assertNull(RoleMap::parse('')->resolve(['skrbniki']));
    }

    public function testGroupsAddUp(): void
    {
        $access = RoleMap::parse(self::MAP)->resolve(['skrbniki', 'jug', 'ekipa sever', 'neznano']);

        self::assertNotNull($access);
        self::assertTrue($access->admin);
        self::assertSame(['sever' => CrewRole::Editor, 'jug' => CrewRole::Viewer], $access->crewRoles);
    }

    /** @param list<string> $groups */
    #[TestWith([['ekipa sever', 'gostje-sever']])]
    #[TestWith([['gostje-sever', 'ekipa sever']])]
    public function testTheStrongerRoleWins(array $groups): void
    {
        self::assertSame(['sever' => CrewRole::Editor], RoleMap::parse(self::MAP)->resolve($groups)?->crewRoles);
        self::assertSame(['a' => CrewRole::Editor], RoleMap::parse('x=viewer@a,y=editor@a,z=viewer@a')->resolve(['x', 'y', 'z'])?->crewRoles);
    }

    public function testMemberOnlyGetsIn(): void
    {
        $access = RoleMap::parse(self::MAP)->resolve(['osebje']);

        self::assertNotNull($access);
        self::assertFalse($access->admin);
        self::assertSame([], $access->crewRoles);
    }

    public function testGroupNamesMayContainAnEqualsSign(): void
    {
        self::assertTrue(RoleMap::parse('cn=skrbniki=admin')->resolve(['cn=skrbniki'])?->admin);
    }

    #[TestWith(['skrbniki'])]
    #[TestWith(['=admin'])]
    #[TestWith(['skrbniki=šef'])]
    #[TestWith(['sever=editor'])]
    #[TestWith(['sever=editor@'])]
    #[TestWith(['sever=editor@Sever'])]
    #[TestWith(['sever=admin@sever'])]
    #[TestWith(["skrbniki=admin\n".'x'])]
    public function testMistakesAreNotGuessedAt(string $map): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RoleMap::parse($map);
    }
}
