<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    private const PERMISSION = 'view_leads_dashboard';

    private const ROLES = [
        'Sales Staff',
        'Sales Supervisor',
        'Area Sales Manager',
        'Regional Sales Manager',
        'Management Manager',
        'Sales Manager',
        'Marketing Staff',
        'Marketing Manager',
        'Management Director',
    ];

    public function up(): void
    {
        $permission = Permission::findOrCreate(self::PERMISSION);

        foreach (self::ROLES as $roleName) {
            Role::where('name', $roleName)->first()?->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        foreach (self::ROLES as $roleName) {
            Role::where('name', $roleName)->first()?->revokePermissionTo(self::PERMISSION);
        }

        Permission::where('name', self::PERMISSION)->first()?->delete();
    }
};
