<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Business roles. "Admin" is Shield's super admin and passes every check via
 * Gate::before, so it needs no explicit permissions. The others get a sensible
 * default set which an Admin can fine-tune later on Settings → Roles.
 */
class RolesSeeder extends Seeder
{
    private const CRUD = ['ViewAny', 'View', 'Create', 'Update', 'Delete', 'DeleteAny'];

    private const READ = ['ViewAny', 'View'];

    private const EDIT = ['ViewAny', 'View', 'Create', 'Update'];

    /** Everything the shop works with day to day. */
    private const OPERATIONS = ['Product', 'ProductVariant', 'ProductAttribute', 'StockMove', 'PurchaseOrder', 'Supplier', 'SourcingCandidate', 'SalesOrder', 'Listing'];

    private const MONEY = ['Expense'];

    private const ACCOUNTING = ['Account', 'Journal', 'JournalEntry', 'Payout'];

    private const MARKETING = ['Keyword', 'ContentPost', 'AdCampaign'];

    private const ADMIN_ONLY = ['Setting', 'Warehouse', 'ImportLog', 'User', 'Role'];

    private const REPORTS = ['View:ProfitReport', 'View:ShopStats', 'View:PlatformSummary', 'View:LowStockVariants'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $sets = [
            'Manager' => [
                ...$this->perms(self::CRUD, [...self::OPERATIONS, ...self::MONEY]),
                ...$this->perms(self::EDIT, ['Setting', 'Warehouse']),
                ...$this->perms(self::READ, ['ImportLog', 'User']),
                ...$this->perms(self::CRUD, self::ACCOUNTING),
                ...$this->perms(self::CRUD, self::MARKETING),
                ...self::REPORTS, 'View:AccountingReports',
            ],
            'Staff' => [
                ...$this->perms(self::EDIT, self::OPERATIONS),
                ...$this->perms(self::EDIT, self::MARKETING),
                ...$this->perms(self::READ, ['Warehouse']),
                'View:ShopStats', 'View:LowStockVariants',
            ],
            'Accountant' => [
                ...$this->perms(self::READ, [...self::OPERATIONS, 'Warehouse', 'ImportLog']),
                ...$this->perms(self::CRUD, self::MONEY),
                ...$this->perms(self::EDIT, ['SalesOrder', 'PurchaseOrder']),
                ...$this->perms(self::CRUD, self::ACCOUNTING),
                ...self::REPORTS, 'View:AccountingReports',
            ],
            'Viewer' => [
                ...$this->perms(self::READ, [...self::OPERATIONS, ...self::MONEY, ...self::MARKETING, 'Warehouse']),
                'View:ShopStats', 'View:LowStockVariants',
            ],
        ];

        Role::findOrCreate('Admin', 'web');

        $new = [];
        foreach (array_unique(array_merge(...array_values($sets))) as $name) {
            if (Permission::findOrCreate($name, 'web')->wasRecentlyCreated) {
                $new[] = $name;
            }
        }

        foreach ($sets as $role => $permissions) {
            $permissions = array_values(array_unique($permissions));
            $model = Role::findOrCreate($role, 'web');
            // Full defaults only on first creation; afterwards only permissions that are new in
            // this version are added, so edits made on the Roles screen survive re-seeding.
            if ($model->wasRecentlyCreated || $model->permissions()->doesntExist()) {
                $model->syncPermissions($permissions);
            } elseif ($added = array_values(array_intersect($permissions, $new))) {
                $model->givePermissionTo($added);
            }
        }

        // Make sure admin-only permissions exist too, so the Roles screen shows them.
        foreach ($this->perms(self::CRUD, [...self::ADMIN_ONLY, ...self::ACCOUNTING]) as $name) {
            Permission::findOrCreate($name, 'web');
        }
    }

    private function perms(array $actions, array $models): array
    {
        $out = [];
        foreach ($models as $model) {
            foreach ($actions as $action) {
                $out[] = "{$action}:{$model}";
            }
        }

        return $out;
    }
}
