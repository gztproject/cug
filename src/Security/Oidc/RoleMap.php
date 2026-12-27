<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use App\Enum\CrewRole;

/**
 * Which group at the identity provider gives what here.
 *
 *     admins=admin,north-heads=admin@north,north-crew=editor@north,north-guests=viewer@north,staff=member
 *
 * "admin" looks after the whole site; "admin@...", "editor@..." and "viewer@..." put the user in
 * that crew; "member" only lets the user in, who then needs an invitation to a crew.
 */
final readonly class RoleMap
{
    /** @param list<array{group: string, admin: bool, crew: ?string, role: ?CrewRole}> $rules */
    private function __construct(private array $rules)
    {
    }

    public static function parse(string $map): self
    {
        $rules = [];
        foreach (explode(',', $map) as $entry) {
            $entry = trim($entry);
            if ('' === $entry) {
                continue;
            }

            // The last "=", since group names may contain one.
            $split = strrpos($entry, '=');
            $group = false === $split ? '' : trim(substr($entry, 0, $split));
            $grant = false === $split ? '' : trim(substr($entry, $split + 1));
            if ('' === $group || 1 !== preg_match('/^(?:(admin)|(member)|(viewer|editor|admin)@([a-z0-9]+(?:-[a-z0-9]+)*))$/', $grant, $match)) {
                throw new \InvalidArgumentException(\sprintf('OIDC_ROLE_MAP: can\'t read "%s". Write group=admin, group=member, group=admin@crew, group=editor@crew or group=viewer@crew.', $entry));
            }

            $rules[] = [
                'group' => $group,
                'admin' => 'admin' === $grant,
                'crew' => ($match[4] ?? '') ?: null,
                'role' => '' !== ($match[3] ?? '') ? CrewRole::from($match[3]) : null,
            ];
        }

        return new self($rules);
    }

    /**
     * The highest role wins when several groups give one in the same crew.
     *
     * @param list<string> $groups
     *
     * @return ?GrantedAccess null when none of the groups is mapped
     */
    public function resolve(array $groups): ?GrantedAccess
    {
        $matched = array_filter($this->rules, static fn (array $rule): bool => \in_array($rule['group'], $groups, true));
        if ([] === $matched) {
            return null;
        }

        $admin = false;
        $crewRoles = [];
        foreach ($matched as $rule) {
            $admin = $admin || $rule['admin'];
            [$crew, $role] = [$rule['crew'], $rule['role']];
            if (null !== $crew && null !== $role && (!isset($crewRoles[$crew]) || $role->includes($crewRoles[$crew]))) {
                $crewRoles[$crew] = $role;
            }
        }

        return new GrantedAccess($admin, $crewRoles);
    }
}
