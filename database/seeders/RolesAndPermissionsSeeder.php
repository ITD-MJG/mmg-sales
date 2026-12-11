<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // ── Generate all model permissions ───────────────────────────────
        $models = [
            'customer_group', 'sub_segment', 'sales_type', 'customer', 'department',
            'distributor', 'activity', 'activity_comment', 'contact', 'product', 'lead', 'opportunity', 'segment',
            'territory', 'position', 'principal', 'milestone', 'item', 'order',
            'target', 'user',
        ];

        $actions = ['view', 'view_any', 'create', 'update', 'delete', 'restore', 'force_delete'];

        foreach ($models as $model) {
            foreach ($actions as $action) {
                Permission::findOrCreate("{$action}_{$model}");
            }
        }

        // ── Custom order permissions ─────────────────────────────────────
        Permission::findOrCreate('update_delivery_order');
        Permission::findOrCreate('update_payment_order');

        // ── Contact action permissions ───────────────────────────────────
        Permission::findOrCreate('import_contacts');
        Permission::findOrCreate('download_contacts_template');
        // ── Customer action permissions ──────────────────────────────────
        Permission::findOrCreate('import_customers');
        Permission::findOrCreate('download_customers_template');

        // ── Report permissions ───────────────────────────────────────────
        $reportPermissions = [
            'view_sales_reports',
            'view_customer_reports',
            'view_product_reports',
            'view_project_reports',
            'view_lead_reports',
            'view_target_reports',
            'view_sales_statistics',
        ];

        foreach ($reportPermissions as $permission) {
            Permission::findOrCreate($permission);
        }

        // ── Report page permissions (Reports nav group) ──────────────────
        // One permission per page in the Reports navigation group. The
        // dashboard-facing permissions above still gate Analytics and the
        // dashboards; these gate the pages themselves, which only Super Admin
        // and the Management department may open.
        $reportPagePermissions = [
            'view_report_sales',
            'view_report_products',
            'view_report_customers',
            'view_report_leads',
            'view_report_targets',
            'view_report_target_achievement',
        ];

        foreach ($reportPagePermissions as $permission) {
            Permission::findOrCreate($permission);
        }

        // ── Dashboard permissions ────────────────────────────────────────
        // Gates /sales and /leads. The old Analytics page used view_sales_reports.
        Permission::findOrCreate('view_sales_dashboard');
        Permission::findOrCreate('view_leads_dashboard');

        // ── Reference data view permissions (shared by many roles) ───────
        $viewReference = [
            'view_any_customer', 'view_customer',
            'view_any_customer_group', 'view_customer_group',
            'view_any_contact', 'view_contact',
            'view_any_segment', 'view_segment',
            'view_any_sub_segment', 'view_sub_segment',
            'view_any_territory', 'view_territory',
            'view_any_principal', 'view_principal',
            'view_any_product', 'view_product',
            'view_any_sales_type', 'view_sales_type',
            'view_any_item', 'view_item',
            'view_any_department', 'view_department',
            'view_any_position', 'view_position',
        ];

        // ── 1. Super Admin ──────────────────────────────────────────────
        // Bypasses all permissions via Gate::before in AppServiceProvider
        Role::findOrCreate('Super Admin');

        // ── 2. Sales Admin ──────────────────────────────────────────────
        // CRUD: Customer, Customer Group, Contact, Segment, Sub Segment, Territory
        $adminSalesPermissions = array_merge([
            'view_any_customer', 'view_customer', 'create_customer', 'update_customer', 'delete_customer', 'restore_customer', 'force_delete_customer',
            'view_any_customer_group', 'view_customer_group', 'create_customer_group', 'update_customer_group', 'delete_customer_group', 'restore_customer_group', 'force_delete_customer_group',
            'view_any_contact', 'view_contact', 'create_contact', 'update_contact', 'delete_contact', 'restore_contact', 'force_delete_contact',
            'import_contacts', 'download_contacts_template',
            'view_any_segment', 'view_segment', 'create_segment', 'update_segment', 'delete_segment', 'restore_segment', 'force_delete_segment',
            'view_any_sub_segment', 'view_sub_segment', 'create_sub_segment', 'update_sub_segment', 'delete_sub_segment', 'restore_sub_segment', 'force_delete_sub_segment',
            'view_any_territory', 'view_territory', 'create_territory', 'update_territory', 'delete_territory',
        ], $viewReference);

        Role::findOrCreate('Sales Admin')->syncPermissions($adminSalesPermissions);

        // ── 3. Import & Purchasing Supervisor ───────────────────────────
        // CRUD: Principal, Product, Distributor
        $supervisorIpPermissions = array_merge([
            'view_any_principal', 'view_principal', 'create_principal', 'update_principal', 'delete_principal', 'restore_principal', 'force_delete_principal',
            'view_any_product', 'view_product', 'create_product', 'update_product', 'delete_product', 'restore_product', 'force_delete_product',
            'view_any_distributor', 'view_distributor', 'create_distributor', 'update_distributor', 'delete_distributor', 'restore_distributor', 'force_delete_distributor',
        ], $viewReference);

        Role::findOrCreate('Import & Purchasing Supervisor')->syncPermissions($supervisorIpPermissions);

        // ── 4. Sales & Marketing department roles ────────────────────────
        // CRUD: Lead, Activity, Order, Target
        $smPermissions = array_merge([
            // Lead
            'view_any_lead', 'view_lead', 'create_lead', 'update_lead', 'delete_lead',
            // Opportunity
            'view_any_opportunity', 'view_opportunity', 'create_opportunity', 'update_opportunity', 'delete_opportunity',
            // Activity
            'view_any_activity', 'view_activity', 'create_activity', 'update_activity', 'delete_activity',
            // Activity Comment
            'view_any_activity_comment', 'view_activity_comment', 'create_activity_comment', 'update_activity_comment', 'delete_activity_comment',
            // Order
            'view_any_order', 'view_order', 'create_order', 'update_order', 'delete_order',
            // Target
            'view_any_target', 'view_target', 'create_target', 'update_target', 'delete_target',
            // Dashboard
            'view_sales_dashboard',
            'view_leads_dashboard',
        ], $viewReference);

        $smRoles = [
            'Sales Staff',
            'Sales Supervisor',
            'Area Sales Manager',
            'Regional Sales Manager',
            'Marketing Staff',
            'Marketing Manager',
            'Sales Manager',
        ];

        foreach ($smRoles as $roleName) {
            Role::findOrCreate($roleName)->syncPermissions($smPermissions);
        }

        // ── 5. Management Director ──────────────────────────────────────
        // Reports access + view reference data + view comments. Distributor is
        // granted explicitly: it is not in the shared reference bundle, since
        // only master-data owners (Import & Purchasing Supervisor) and global
        // viewers should reach it.
        //
        // Leads and Activities are the one place a global viewer writes: they
        // may create and edit both, but never delete (BasePolicy::before()).
        $directorPermissions = array_merge($reportPermissions, $reportPagePermissions, $viewReference, [
            'view_any_distributor', 'view_distributor',
            'view_any_activity_comment', 'view_activity_comment',
            'view_any_lead', 'view_lead', 'create_lead', 'update_lead',
            'view_any_activity', 'view_activity', 'create_activity', 'update_activity',
            'view_sales_dashboard',
            'view_leads_dashboard',
        ]);

        Role::findOrCreate('Management Director')->syncPermissions($directorPermissions);

        // ── 6. Report access (add report permissions to specific roles) ──
        $reportRoles = [
            'Regional Sales Manager',
            'Area Sales Manager',
            'Marketing Manager',
            'Sales Manager',
        ];

        foreach ($reportRoles as $roleName) {
            Role::where('name', $roleName)->first()?->givePermissionTo($reportPermissions);
        }

        // ── Clean up: strip permissions from old generic roles ───────────
        $oldGenericRoles = ['Admin', 'Director', 'Staff', 'Supervisor', 'Manager'];

        foreach ($oldGenericRoles as $roleName) {
            Role::where('name', $roleName)->first()?->syncPermissions([]);
        }

        // ── Clean up: strip permissions from non-S&M dept roles ─────────
        $otherDeptRoles = [
            'TSS Staff', 'Finance & Accounting Staff', 'RQA Staff',
            'Finance & Accounting Supervisor', 'TSS Supervisor',
            'TSS Manager',
        ];

        foreach ($otherDeptRoles as $roleName) {
            Role::where('name', $roleName)->first()?->syncPermissions([]);
        }

        // ── Clean up: revoke Distributor view from roles that should not have it ──
        // These roles are not otherwise managed here (they hold their own 40+ perms),
        // so only the two distributor view grants are revoked — never syncPermissions([]).
        foreach (['Sales Representative', 'Sales Supervisor Clinical Diagnostic', 'Sales Staff', 'Sales Supervisor'] as $roleName) {
            $role = Role::where('name', $roleName)->first();

            if ($role) {
                $role->revokePermissionTo(['view_any_distributor', 'view_distributor']);
            }
        }

        // ── 7. Logistics Staff ──────────────────────────────────────────
        // Full order visibility + shipping status updates
        Role::findOrCreate('Logistics Staff')
            ->syncPermissions([
                'view_any_order', 'view_order', 'update_order',
            ])
            ->givePermissionTo('update_delivery_order');

        // ── 8. Finance & Accounting Staff ───────────────────────────────
        Role::findOrCreate('Finance & Accounting Staff')
            ->givePermissionTo('update_payment_order');

        // ── 9. Product ladder ───────────────────────────────────────────
        // Product Manager, Jr Product Manager and Product Executive are created
        // by the Roles admin screen, so they exist long before anyone seeds.
        // Without this block a re-seed leaves them empty and every user on them
        // renders an empty navigation. The bundle is the one the product ladder
        // already runs on in production; keep it in step with migration
        // 2026_10_30_000001_grant_product_role_permissions.
        $productPermissions = array_merge([
            // Lead
            'view_any_lead', 'view_lead', 'create_lead', 'update_lead', 'delete_lead',
            // Opportunity
            'view_any_opportunity', 'view_opportunity', 'create_opportunity', 'update_opportunity', 'delete_opportunity',
            // Activity
            'view_any_activity', 'view_activity', 'create_activity', 'update_activity', 'delete_activity',
            // Activity comment
            'view_any_activity_comment', 'view_activity_comment', 'create_activity_comment', 'update_activity_comment', 'delete_activity_comment',
            'restore_activity_comment', 'force_delete_activity_comment',
            // Order
            'view_any_order', 'view_order', 'create_order', 'update_order', 'delete_order',
            // Target
            'view_any_target', 'view_target', 'create_target', 'update_target', 'delete_target',
            // Reference data
            'view_any_item', 'view_item',
            'view_any_position', 'view_position',
            'view_any_sales_type', 'view_sales_type',
            'view_any_segment', 'view_segment',
            'view_any_sub_segment', 'view_sub_segment',
            'view_any_territory', 'view_territory',
        ], $reportPermissions, [
            'view_monthly_revenue_widget',
            'view_principal_revenue_widget',
            'view_top_selling_products_widget',
        ]);

        $productRoles = [
            'Product Executive',
            'Jr Product Manager',
            'Product Manager',
            // Dotted spellings predate the canonical names in App\Enums\Role
            // and are still held by live users.
            'Jr. Product Manager',
            'Sr. Product Manager',
        ];

        foreach ($productRoles as $roleName) {
            // Only fill roles that exist and are empty; never clobber a bundle
            // an operator has customised by hand.
            $role = Role::where('name', $roleName)->first();

            if ($role && ! $role->permissions()->exists()) {
                $role->syncPermissions($productPermissions);
            }
        }
    }
}
