<?php

require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/SecurityHelper.php';
require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/TestBootstrapHelper.php';

beforeEach(function (): void {
    TestBootstrapHelper::ensurePluginInstalled('projects');
    config(['project-progress.enabled' => true]);
});

it('shows the authenticated account name safely and uses the existing web logout route', function (): void {
    $user = SecurityHelper::authenticateWithPermissions([])->refresh();
    $user->update(['name' => 'Aliff <script>alert(1)</script>']);
    $response = $this->actingAs($user, 'web')->get('/admin/v2/project-progress')->assertOk();
    $html = $response->getContent();
    preg_match('/<meta name="workspace-account" content="([^"]*)">/', $html, $matches);
    $account = json_decode(html_entity_decode($matches[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    expect($account['name'])->toBe($user->name)
        ->and($account['logout_url'])->toBe(route('filament.admin.auth.logout'))
        ->and($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->toContain('accountTrigger', 'data-appearance="system"', 'method="POST"', 'account-menu.js');
});

it('does not expose the workspace account menu to guests', function (): void {
    $this->get('/admin/v2/project-progress')->assertRedirect();
});

it('denies workspace access for inactive users', function (): void {
    $user = SecurityHelper::authenticateWithPermissions([])->refresh();
    $user->update(['is_active' => false]);
    $this->actingAs($user, 'web')->get('/admin/v2/project-progress')->assertForbidden();
});

it('signs out through the existing web guard logout action', function (): void {
    $user = SecurityHelper::authenticateWithPermissions([])->refresh();
    $this->actingAs($user, 'web')->post(route('filament.admin.auth.logout'))->assertRedirect();
    $this->assertGuest('web');
});
