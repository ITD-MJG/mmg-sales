<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Live role names drifted from the seeder's canonical ladder, so the static
     * list in the previous migration missed most of the sales/marketing roles.
     * Grant the new dashboard to everyone who could already open the sales one.
     */
    public function up(): void
    {
        $source = Permission::where('guard_name', 'web')->where('name', 'view_sales_dashboard')->first();
        $target = Permission::where('guard_name', 'web')->where('name', 'view_leads_dashboard')->first();

        if ($source === null || $target === null) {
            return;
        }

        $source->roles()->each(fn (Role $role) => $role->givePermissionTo($target));
    }

    public function down(): void
    {
        // Grants are additive; revoking them on rollback would lock users out.
    }
};
