<?php

namespace App\Support\Navigation;

use App\Support\Profile\Profile;
use App\Domain\Identity\Models\User;

/**
 * The short main navigation. Items appear only when they exist in this phase
 * and the person is allowed to use them. Later phases add their workspaces here.
 */
final class NavigationRegistry
{
    /** @return list<NavItem> */
    public static function for(User $user): array
    {
        $items = [new NavItem('Dashboard', 'dashboard', 'layout-dashboard')];

        if (Profile::current()->isSchool()) {
            if ($user->canAny(['students.view', 'students.view_all', 'students.manage'])) {
                $items[] = new NavItem('Students', 'students.index', 'graduation-cap', ['students.*']);
            }

            if ($user->canAny(['staff.view', 'staff.manage'])) {
                $items[] = new NavItem('Staff', 'staff.index', 'users', ['staff.*']);
            }

            if ($user->canAny(['academics.view', 'academics.manage'])) {
                $items[] = new NavItem('Academics', 'academics.sessions', 'book-open', ['academics.*']);
            }

            if ($user->can('exams.view')) {
                $items[] = new NavItem('Examinations', 'exams.index', 'clipboard-list', ['exams.*']);
            }

            if ($user->can('exams.take')) {
                $items[] = new NavItem('My exams', 'student.exams', 'clipboard-check', ['student.*']);
            }
        }

        if ($user->can('questions.view')) {
            $items[] = new NavItem('Question bank', 'questions.index', 'library', ['questions.*', 'topics.*']);
        }

        if (Profile::current()->isCentral() && $user->can('taxonomy.manage')) {
            $items[] = new NavItem('Subjects and levels', 'taxonomy.index', 'tags', ['taxonomy.*']);
        }

        if ($user->can('system.health.view')) {
            $items[] = new NavItem('System health', 'system.health', 'activity');
        }

        $settingsRoute = SettingsTabs::firstRoute($user);
        if ($settingsRoute !== null) {
            $items[] = new NavItem('Settings', $settingsRoute, 'settings', ['users.*', 'roles.*', 'settings.*', 'audit.*']);
        }

        return $items;
    }
}
