<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        /* ── Roles ── */
        $admin = Role::firstOrCreate(['slug' => 'admin'], [
            'name' => 'Administrator',
            'description' => 'Full system access',
        ]);

        $moderator = Role::firstOrCreate(['slug' => 'moderator'], [
            'name' => 'Moderator',
            'description' => 'Content moderation access',
        ]);

        $editor = Role::firstOrCreate(['slug' => 'editor'], [
            'name' => 'Editor',
            'description' => 'Can create and edit content',
        ]);

        $user = Role::firstOrCreate(['slug' => 'user'], [
            'name' => 'User',
            'description' => 'Regular user',
            'is_default' => true,
        ]);

        /* ── Permissions ── */
        $permissions = [
            // Admin panel
            ['slug' => 'admin.access',          'name' => 'Access Admin Panel',       'group' => 'admin'],

            // Users
            ['slug' => 'users.view',            'name' => 'View Users',               'group' => 'users'],
            ['slug' => 'users.create',          'name' => 'Create Users',             'group' => 'users'],
            ['slug' => 'users.edit',            'name' => 'Edit Users',               'group' => 'users'],
            ['slug' => 'users.delete',          'name' => 'Delete Users',             'group' => 'users'],
            ['slug' => 'users.ban',             'name' => 'Ban/Unban Users',          'group' => 'users'],

            // News
            ['slug' => 'news.view',             'name' => 'View News',                'group' => 'news'],
            ['slug' => 'news.create',           'name' => 'Create News',              'group' => 'news'],
            ['slug' => 'news.edit',             'name' => 'Edit News',                'group' => 'news'],
            ['slug' => 'news.delete',           'name' => 'Delete News',              'group' => 'news'],
            ['slug' => 'news.publish',          'name' => 'Publish News',             'group' => 'news'],

            // Channels
            ['slug' => 'channels.view',         'name' => 'View Channels',            'group' => 'channels'],
            ['slug' => 'channels.create',       'name' => 'Create Channels',          'group' => 'channels'],
            ['slug' => 'channels.edit',         'name' => 'Edit Channels',            'group' => 'channels'],
            ['slug' => 'channels.delete',       'name' => 'Delete Channels',          'group' => 'channels'],

            // Matches
            ['slug' => 'matches.view',          'name' => 'View Matches',             'group' => 'matches'],
            ['slug' => 'matches.create',        'name' => 'Create Matches',           'group' => 'matches'],
            ['slug' => 'matches.edit',          'name' => 'Edit Matches',             'group' => 'matches'],
            ['slug' => 'matches.delete',        'name' => 'Delete Matches',           'group' => 'matches'],

            // Categories
            ['slug' => 'categories.manage',     'name' => 'Manage Categories',        'group' => 'categories'],

            // Comments (future)
            ['slug' => 'comments.view',         'name' => 'View Comments',            'group' => 'comments'],
            ['slug' => 'comments.create',       'name' => 'Create Comments',          'group' => 'comments'],
            ['slug' => 'comments.edit.own',     'name' => 'Edit Own Comments',        'group' => 'comments'],
            ['slug' => 'comments.delete.own',   'name' => 'Delete Own Comments',      'group' => 'comments'],
            ['slug' => 'comments.moderate',     'name' => 'Moderate Comments',        'group' => 'comments'],

            // Settings
            ['slug' => 'settings.manage',       'name' => 'Manage Settings',          'group' => 'settings'],
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['slug' => $perm['slug']], $perm);
        }

        /* ── Assign permissions to roles ── */

        // Admin gets everything
        $admin->permissions()->sync(Permission::pluck('id'));

        // Moderator
        $moderator->givePermission(
            'admin.access',
            'users.view', 'users.ban',
            'news.view', 'news.create', 'news.edit', 'news.publish',
            'channels.view',
            'matches.view', 'matches.create', 'matches.edit',
            'categories.manage',
            'comments.view', 'comments.create', 'comments.edit.own', 'comments.delete.own', 'comments.moderate',
        );

        // Editor
        $editor->givePermission(
            'admin.access',
            'news.view', 'news.create', 'news.edit',
            'channels.view',
            'matches.view',
            'comments.view', 'comments.create', 'comments.edit.own', 'comments.delete.own',
        );

        // Regular user
        $user->givePermission(
            'news.view',
            'comments.view', 'comments.create', 'comments.edit.own', 'comments.delete.own',
        );
    }
}
