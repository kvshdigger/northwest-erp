<?php

use App\Models\HrRecord;
use App\Services\BusinessWorkspace;
use App\Services\HrWorkflows;
use Webkul\Employee\Models\Employee;
use Webkul\PluginManager\Package;

require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/SecurityHelper.php';
require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/TestBootstrapHelper.php';

beforeEach(function (): void {
    foreach (['projects', 'employees', 'time-off'] as $module) {
        TestBootstrapHelper::ensurePluginInstalled($module);
    }
    config(['project-progress.enabled' => true]);
});

it('reactivates V2 HR without replacing employee data and grants only the requested administrator access', function (): void {
    $user = SecurityHelper::authenticateWithPermissions([])->refresh();
    $employee = Employee::factory()->create(['company_id' => $user->default_company_id, 'user_id' => null, 'name' => 'Existing HR record']);
    $original = $employee->fresh()->getAttributes();
    $employeeCount = Employee::count();
    $workflowCount = HrRecord::count();
    $companies = $user->allowedCompanies()->pluck('companies.id')->all();
    foreach (['employees', 'time-off'] as $module) {
        Package::getPackagePlugin($module)->update(['is_active' => false, 'is_installed' => false]);
    }
    expect(app(HrWorkflows::class)->enabled())->toBeFalse();
    $this->artisan('v2:enable-hr', ['--email' => $user->email])->assertSuccessful();
    $user->refresh()->unsetRelation('permissions');
    foreach (['employees', 'departments', 'leave'] as $section) {
        expect(app(BusinessWorkspace::class)->section($user, 'people', $section)['state'])->toBe('available');
    }
    foreach (['attendance', 'payroll', 'documents', 'expenses'] as $group) {
        expect(app(HrWorkflows::class)->manager($user, $group))->toBeTrue()->and(app(HrWorkflows::class)->manager($user, $group, true))->toBeTrue();
    }
    $this->artisan('v2:enable-hr', ['--email' => $user->email])->assertSuccessful();
    expect($employee->fresh()->getAttributes())->toBe($original)->and(Employee::count())->toBe($employeeCount)->and(HrRecord::count())->toBe($workflowCount)->and($user->allowedCompanies()->pluck('companies.id')->all())->toBe($companies);
    $other = SecurityHelper::authenticateWithPermissions([])->refresh();
    expect(app(BusinessWorkspace::class)->section($other, 'people', 'employees')['state'])->toBe('restricted')->and(app(HrWorkflows::class)->manager($other, 'payroll'))->toBeFalse();
});
