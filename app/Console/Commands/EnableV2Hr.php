<?php

namespace App\Console\Commands;

use App\Services\HrWorkflows;
use App\Services\NativeHr;
use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Webkul\Employee\Models\Department;
use Webkul\Employee\Models\Employee;
use Webkul\Employee\Policies\DepartmentPolicy;
use Webkul\Employee\Policies\EmployeePolicy;
use Webkul\PluginManager\Package;
use Webkul\PluginManager\PackageServiceProvider;
use Webkul\Security\Models\User;
use Webkul\Support\Services\CompanyContext;
use Webkul\TimeOff\Models\Leave;
use Webkul\TimeOff\Policies\LeavePolicy;

class EnableV2Hr extends Command
{
    protected $signature = 'v2:enable-hr {--email= : Existing HR administrator to receive V2 HR access}';

    protected $description = 'Activate Employees and Time Off for V2 without sample data or destructive seeders';

    public function handle(): int
    {
        $packages = [];
        foreach (app()->getProviders(PackageServiceProvider::class) as $provider) {
            $package = new Package;
            $package->setBasePath(dirname((new \ReflectionClass($provider))->getFileName()));
            $provider->configureCustomPackage($package);
            $packages[$package->name] = $package;
        }
        $visited = [];
        $install = function (string $name) use (&$install, &$visited, $packages): void {
            if (isset($visited[$name])) {
                return;
            }
            $package = $packages[$name] ?? throw new \RuntimeException('Missing module manifest: '.$name);
            $visited[$name] = true;
            foreach ($package->dependencies as $dependency) {
                $install($dependency);
            }
            foreach (['migrationFileNames'=>'migrations', 'settingFileNames'=>'settings'] as $property=>$directory) {
                $paths = [];
                foreach ($package->$property as $file) {
                    $path = $package->basePath('../database/'.$directory.'/'.$file.'.php');
                    if (! is_file($path)) {
                        throw new \RuntimeException('Missing migration: '.$file);
                    }
                    $paths[] = Str::after($path, base_path().DIRECTORY_SEPARATOR);
                }
                if ($paths && $this->call('migrate', ['--path'=>$paths, '--force'=>true, '--no-interaction'=>true]) !== 0) {
                    throw new \RuntimeException('Migration failed: '.$name);
                }
            }
            $plugin = $package->updateOrCreate();
            foreach ($package->dependencies as $dependency) {
                $plugin->dependencies()->syncWithoutDetaching(Package::getPackagePlugin($dependency));
            }
            $this->info('Enabled '.$name.' (no seeders executed).');
        };
        foreach (['employees', 'time-off'] as $name) {
            $install($name);
        }
        foreach (['employees_employees', 'employees_departments', 'time_off_leaves', 'time_off_leave_types', 'v2_hr_records'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new \RuntimeException('Required HR table missing: '.$table);
            }
        }
        Gate::policy(Employee::class, EmployeePolicy::class);
        Gate::policy(Department::class, DepartmentPolicy::class);
        Gate::policy(Leave::class, LeavePolicy::class);
        $permissions = [];
        foreach (['employee_employee', 'employee_department', 'time_off_time::off'] as $resource) {
            foreach (['view_any', 'view', 'create', 'update'] as $action) {
                $permissions[] = Permission::findOrCreate($action.'_'.$resource, 'web');
            }
        }
        foreach (['attendance', 'payroll', 'documents', 'expenses'] as $group) {
            foreach (['manage', 'approve'] as $action) {
                $permissions[] = Permission::findOrCreate('v2_hr_'.$action.'_'.$group, 'web');
            }
        }
        $roleNames = array_unique([Utils::getPanelUserRoleName(), config('filament-shield.super_admin.name', 'super_admin'), 'admin', 'administrator']);
        foreach (Role::whereIn('name', $roleNames)->get() as $role) {
            $role->givePermissionTo($permissions);
        }
        if ($email = $this->option('email')) {
            $user = User::where('email', $email)->where('is_active', true)->firstOrFail();
            $user->givePermissionTo($permissions);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $user->unsetRelation('permissions');
            Auth::shouldUse('web');
            Auth::guard('web')->setUser($user);
            app()->forgetInstance(CompanyContext::class);
            foreach (['employees', 'departments', 'leave'] as $kind) {
                if (! app(NativeHr::class)->available($user, $kind)) {
                    throw new \RuntimeException('HR section unavailable after activation: '.$kind.'; installed='.(int) Package::isPluginInstalled($kind === 'leave' ? 'time-off' : 'employees').'; permission='.(int) $user->can('viewAny', app(NativeHr::class)->model($kind)));
                }
                app(NativeHr::class)->form($user, $kind);
                $this->info('Verified HR form: '.$kind);
            }
            foreach (['attendance', 'payroll', 'documents', 'payroll-rules', 'compensation', 'expenses', 'checklists'] as $kind) {
                app(HrWorkflows::class)->form($user, $kind, false);
                $this->info('Verified HR workflow: '.$kind);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->info('V2 Employees and HR activated. Existing records and company access preserved.');

        return self::SUCCESS;
    }
}
