<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserManagementSeeder extends Seeder
{
    /**
     * Seed User Management tables: roles, permissions, permission_role, role_user, activity_logs.
     */
    public function run(): void
    {
        // ==========================================
        // 1. Seed Generic Roles (Admin, Manager, Staff, User)
        // ==========================================
        $rolesData = [
            [
                'name' => 'Admin',
                'slug' => 'admin',
                'description' => 'Organization administrator with full workspace management permissions',
            ],
            [
                'name' => 'Manager',
                'slug' => 'manager',
                'description' => 'Operations manager handling catalog, reports, and team members',
            ],
            [
                'name' => 'Staff',
                'slug' => 'staff',
                'description' => 'Standard team member handling day-to-day operations',
            ],
            [
                'name' => 'User',
                'slug' => 'user',
                'description' => 'Basic read-only or customer-level account',
            ],
        ];

        $roles = [];
        foreach ($rolesData as $data) {
            $role = Role::where('guard_name', 'web')
                ->where(function ($q) use ($data) {
                    $q->where('name', $data['name'])
                        ->orWhere('name', strtolower($data['name']))
                        ->orWhere('slug', $data['slug']);
                })
                ->first();

            if ($role) {
                $role->update([
                    'slug' => $data['slug'],
                    'description' => $data['description'] ?? $role->description,
                ]);
            } else {
                $role = Role::create([
                    'name' => $data['name'],
                    'slug' => $data['slug'],
                    'description' => $data['description'],
                    'guard_name' => 'web',
                ]);
            }

            $roles[$data['slug']] = $role;
        }

        // ==========================================
        // 2. Seed Generic Permissions (Access permissions)
        // ==========================================
        $permissionsData = [
            // User Management
            ['name' => 'View Users', 'slug' => 'view-users', 'module' => 'users'],
            ['name' => 'Create Users', 'slug' => 'create-users', 'module' => 'users'],
            ['name' => 'Edit Users', 'slug' => 'edit-users', 'module' => 'users'],
            ['name' => 'Delete Users', 'slug' => 'delete-users', 'module' => 'users'],

            // Role Management
            ['name' => 'View Roles', 'slug' => 'view-roles', 'module' => 'roles'],
            ['name' => 'Manage Roles', 'slug' => 'manage-roles', 'module' => 'roles'],

            // Catalog & Products Management
            ['name' => 'View Products', 'slug' => 'view-products', 'module' => 'catalog'],
            ['name' => 'Manage Products', 'slug' => 'manage-products', 'module' => 'catalog'],
            ['name' => 'View Categories', 'slug' => 'view-categories', 'module' => 'catalog'],
            ['name' => 'Manage Categories', 'slug' => 'manage-categories', 'module' => 'catalog'],
            ['name' => 'View Brands', 'slug' => 'view-brands', 'module' => 'catalog'],
            ['name' => 'Manage Brands', 'slug' => 'manage-brands', 'module' => 'catalog'],

            // Reports & Logs
            ['name' => 'View Reports', 'slug' => 'view-reports', 'module' => 'reports'],
            ['name' => 'View Activity Logs', 'slug' => 'view-activity-logs', 'module' => 'logs'],
        ];

        $permissions = [];
        foreach ($permissionsData as $perm) {
            $permission = Permission::where('guard_name', 'web')
                ->where(function ($q) use ($perm) {
                    $q->where('name', $perm['name'])
                        ->orWhere('name', $perm['slug'])
                        ->orWhere('slug', $perm['slug']);
                })
                ->first();

            if ($permission) {
                $permission->update([
                    'slug' => $perm['slug'],
                    'module' => $perm['module'],
                    'description' => "Permission to {$perm['name']}",
                ]);
            } else {
                $permission = Permission::create([
                    'name' => $perm['name'],
                    'slug' => $perm['slug'],
                    'module' => $perm['module'],
                    'description' => "Permission to {$perm['name']}",
                    'guard_name' => 'web',
                ]);
            }

            $permissions[$perm['slug']] = $permission;
        }

        // ==========================================
        // 3. permission_role (Role permissions mapping)
        // ==========================================
        $roles['admin']->permissions()->sync(collect($permissions)->pluck('id'));

        $roles['manager']->permissions()->sync([
            $permissions['view-users']->id,
            $permissions['view-products']->id,
            $permissions['manage-products']->id,
            $permissions['view-categories']->id,
            $permissions['manage-categories']->id,
            $permissions['view-brands']->id,
            $permissions['manage-brands']->id,
            $permissions['view-reports']->id,
            $permissions['view-activity-logs']->id,
        ]);

        $roles['staff']->permissions()->sync([
            $permissions['view-products']->id,
            $permissions['manage-products']->id,
            $permissions['view-categories']->id,
            $permissions['view-brands']->id,
        ]);

        $roles['user']->permissions()->sync([
            $permissions['view-products']->id,
            $permissions['view-categories']->id,
            $permissions['view-brands']->id,
        ]);

        // ==========================================
        // 4. users & role_user (Seed System Users & User-Role Mapping)
        // ==========================================
        $defaultTenant = Tenant::first();

        $usersData = [
            [
                'name' => 'Organization Admin',
                'email' => 'admin@system.com',
                'role' => 'admin',
            ],
            [
                'name' => 'Operations Manager',
                'email' => 'manager@system.com',
                'role' => 'manager',
            ],
            [
                'name' => 'Operations Staff',
                'email' => 'staff@system.com',
                'role' => 'staff',
            ],
        ];

        foreach ($usersData as $u) {
            $user = User::firstOrCreate(
                ['email' => $u['email']],
                [
                    'name' => $u['name'],
                    'tenant_id' => $defaultTenant?->id,
                    'password' => Hash::make('password123'),
                ]
            );

            if (! $user->tenant_id && $defaultTenant) {
                $user->update(['tenant_id' => $defaultTenant->id]);
            }

            $user->roles()->syncWithoutDetaching([$roles[$u['role']]->id]);

            ActivityLog::firstOrCreate(
                [
                    'user_id' => $user->id,
                    'action' => 'user_initialized',
                ],
                [
                    'description' => "User account for [{$user->name}] was seeded and assigned role [{$roles[$u['role']]->name}]",
                    'subject_type' => User::class,
                    'subject_id' => $user->id,
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'SystemSeeder/1.0',
                    'properties' => ['role' => $u['role']],
                ]
            );
        }
    }
}
