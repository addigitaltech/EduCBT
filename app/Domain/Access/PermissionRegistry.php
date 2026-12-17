<?php

namespace App\Domain\Access;

use App\Support\Profile\Profile;

/**
 * The single list of permissions. Permissions are defined in code and seeded to
 * the database; users can only assign them to roles, never invent new ones.
 * Later phases add their own keys here.
 */
final class PermissionRegistry
{
    /**
     * @return array<string, array{scope: string, group: string, description: string}>
     */
    public static function all(): array
    {
        return [
            'users.view' => ['scope' => 'shared', 'group' => 'Users', 'description' => 'See the list of users'],
            'users.manage' => ['scope' => 'shared', 'group' => 'Users', 'description' => 'Add users, change their roles and reset passwords'],
            'roles.view' => ['scope' => 'shared', 'group' => 'Roles', 'description' => 'See roles and what they allow'],
            'roles.manage' => ['scope' => 'shared', 'group' => 'Roles', 'description' => 'Create roles and change what they allow'],
            'settings.view' => ['scope' => 'shared', 'group' => 'Settings', 'description' => 'See security and appearance settings'],
            'settings.manage' => ['scope' => 'shared', 'group' => 'Settings', 'description' => 'Change security and appearance settings'],
            'audit.view' => ['scope' => 'shared', 'group' => 'Audit', 'description' => 'Read the audit log'],
            'system.health.view' => ['scope' => 'shared', 'group' => 'System', 'description' => 'See system health'],

            // School profile (Phase 2)
            'school.profile.manage' => ['scope' => 'school', 'group' => 'School', 'description' => 'Change the school profile and run the setup wizard'],
            'academics.view' => ['scope' => 'school', 'group' => 'Academics', 'description' => 'See sessions, terms, classes, arms and subjects'],
            'academics.manage' => ['scope' => 'school', 'group' => 'Academics', 'description' => 'Change sessions, terms, classes, arms and subjects'],
            'students.view' => ['scope' => 'school', 'group' => 'Students', 'description' => 'See students in the classes you teach'],
            'students.view_all' => ['scope' => 'school', 'group' => 'Students', 'description' => 'See every student in the school'],
            'students.manage' => ['scope' => 'school', 'group' => 'Students', 'description' => 'Add and change students, guardians and enrolments'],
            'students.credentials' => ['scope' => 'school', 'group' => 'Students', 'description' => 'Issue and reset student sign-in details'],
            'students.import' => ['scope' => 'school', 'group' => 'Students', 'description' => 'Import students from a file'],
            'staff.view' => ['scope' => 'school', 'group' => 'Staff', 'description' => 'See staff and what they teach'],
            'staff.manage' => ['scope' => 'school', 'group' => 'Staff', 'description' => 'Add and change staff and issue their sign-in details'],
            'staff.import' => ['scope' => 'school', 'group' => 'Staff', 'description' => 'Import staff from a file'],
            'teaching.manage' => ['scope' => 'school', 'group' => 'Staff', 'description' => 'Assign teachers to classes and subjects'],
        ];
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    /**
     * @return array<string, array{scope: string, group: string, description: string}>
     */
    public static function forProfile(Profile $profile): array
    {
        return array_filter(
            self::all(),
            fn (array $definition) => in_array($definition['scope'], ['shared', $profile->value], true),
        );
    }
}
