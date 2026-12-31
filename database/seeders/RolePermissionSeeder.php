<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $resources = [
            'category', 'occasion', 'product', 'surprise_package', 'artist', 'artist_service',
            'order', 'testimonial_showcase', 'customer_feedback', 'user', 'role',
        ];
        $actions = ['view_any', 'view', 'create', 'update', 'delete', 'delete_any', 'restore', 'restore_any', 'force_delete', 'force_delete_any', 'replicate', 'reorder'];
        $permissions = [];

        foreach ($resources as $resource) {
            foreach ($actions as $action) {
                $name = "{$action}_{$resource}";
                $permissions[$name] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }
        }

        $financialPermissions = [
            'view_financial_reports', 'view_reports', 'view_stats_overview',
            'view_revenue_trend_chart', 'view_revenue_by_category_chart',
            'view_revenue_by_package_chart', 'view_revenue_by_country_chart',
            'view_artist_performance_table', 'view_order_profitability_table',
        ];

        foreach (array_merge(['advance_order_stage', 'upload_delivery_proof', 'manage_artist_bookings', 'manage_site_configuration'], $financialPermissions) as $name) {
            $permissions[$name] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $roles = [
            'super_admin' => array_keys($permissions),
            'operations_manager' => array_merge([
                'view_any_order', 'view_order', 'update_order', 'advance_order_stage',
                'upload_delivery_proof', 'manage_artist_bookings', 'view_any_user', 'view_user',
                'view_any_testimonial_showcase', 'view_testimonial_showcase', 'create_testimonial_showcase',
                'update_testimonial_showcase', 'view_any_customer_feedback', 'view_customer_feedback',
            ], $financialPermissions),
            'catalog_artist_manager' => [],
            'finance_auditor' => array_merge(['view_any_order', 'view_order'], $financialPermissions),
        ];

        foreach (['category', 'occasion', 'product', 'surprise_package', 'artist', 'artist_service'] as $resource) {
            foreach ($actions as $action) {
                $roles['catalog_artist_manager'][] = "{$action}_{$resource}";
            }
        }

        foreach ($roles as $name => $assigned) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions(array_map(
                fn (string $permission) => $permissions[$permission],
                array_values(array_unique($assigned)),
            ));
        }
    }
}
