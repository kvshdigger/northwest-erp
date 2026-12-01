<?php

namespace App\Services;

use App\Models\BusinessEvent;
use App\Models\CompanyEmailSetting;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Webkul\Security\Models\User;

class CompanyEmailSettings
{
    public function read(User $user, int $companyId): array
    {
        abort_unless(app(FinanceDocuments::class)->canConfigure($user), 403);
        $company = app(FinanceDocuments::class)->company($user, $companyId);
        $branding = app(FinanceDocuments::class)->snapshot($company);
        $record = CompanyEmailSetting::where('company_id', $companyId)->first();
        $values = $record?->credentials ?? [];
        unset($values['password']);

        return ['company_id' => $companyId, 'revision' => $record?->revision ?? 0, 'enabled' => $record?->enabled ?? false, 'password_saved' => filled($record?->credentials['password'] ?? null), 'tested_at' => $record?->tested_at?->toIso8601String(), 'test_recipient' => $user->email, 'values' => $values + ['host' => '', 'port' => 587, 'encryption' => 'tls', 'username' => '', 'from_address' => $branding['email'] ?? '', 'from_name' => $branding['display_name']]];
    }

    public function save(User $user, array $data): array
    {
        abort_unless(app(FinanceDocuments::class)->canConfigure($user), 403);

        return (new CompanyEmailSetting)->getConnection()->transaction(function () use ($user, $data): array {
            app(FinanceDocuments::class)->company($user, (int) $data['company_id'], true);
            $record = CompanyEmailSetting::where('company_id', $data['company_id'])->lockForUpdate()->first();
            abort_unless(($record?->revision ?? 0) === (int) $data['revision'], 409, 'Email settings changed. Reopen before saving.');
            $credentials = collect($data)->only(['host', 'port', 'encryption', 'username', 'from_address', 'from_name'])->all();
            $credentials['password'] = $data['password'] ?? ($record?->credentials['password'] ?? null);
            if ($data['clear_password'] ?? false) {
                $credentials['password'] = null;
            }
            if ($data['enabled'] && ! filled($credentials['password'])) {
                throw ValidationException::withMessages(['password' => 'Enter the SMTP password before enabling automatic PO emails.']);
            }
            abort_unless(($data['encryption'] === 'ssl') === ((int) $data['port'] === 465), 422, 'Use SSL with port 465, or STARTTLS with port 587 / 2525.');
            $record ??= new CompanyEmailSetting(['company_id' => $data['company_id'], 'revision' => 0]);
            $record->fill(['credentials' => $credentials, 'enabled' => $data['enabled'], 'tested_at' => null, 'revision' => $record->revision + 1])->save();
            BusinessEvent::create(['company_id' => $record->company_id, 'actor_id' => $user->id, 'kind' => 'finance-email-settings', 'record_id' => $record->id, 'action' => 'saved', 'changes' => ['revision' => $record->revision, 'enabled' => $record->enabled]]);

            return $this->read($user, $record->company_id);
        });
    }

    public function configured(int $companyId): ?bool
    {
        $record = CompanyEmailSetting::where('company_id', $companyId)->first();

        return $record ? $record->enabled && filled($record->credentials['password'] ?? null) : null;
    }

    public function mailer(int $companyId, bool $testing = false): ?Mailer
    {
        $record = CompanyEmailSetting::where('company_id', $companyId)->first();
        if (! $record) {
            return null;
        }
        abort_unless(($testing || $record->enabled) && filled($record->credentials['password'] ?? null), 422, 'Save complete SMTP details before sending.');
        $values = $record->credentials;

        $mailer = Mail::build(['transport' => 'smtp', 'scheme' => $values['encryption'] === 'ssl' ? 'smtps' : 'smtp', 'host' => $values['host'], 'port' => (int) $values['port'], 'username' => $values['username'], 'password' => $values['password'], 'require_tls' => true, 'timeout' => 15, 'from' => ['address' => $values['from_address'], 'name' => $values['from_name']]]);
        $mailer->alwaysFrom($values['from_address'], $values['from_name']);

        return $mailer;
    }

    public function test(User $user, array $data): array
    {
        $settings = $this->read($user, (int) $data['company_id']);
        abort_unless($settings['revision'] === (int) $data['revision'], 409, 'Save or reopen your email settings before testing.');
        abort_unless(filter_var($user->email, FILTER_VALIDATE_EMAIL), 422, 'Your account needs a valid email address to receive a test.');
        try {
            $mailer = $this->mailer($settings['company_id'], true);
            abort_unless($mailer, 422, 'Save SMTP details before sending a test email.');
            $mailer->raw('Your Northwest ERP email connection is working. Confirmed purchase orders will use this connection when automatic PO emails are enabled.', function ($message) use ($user): void {
                $message->to($user->email)->subject('Northwest ERP — Email connection test');
            });
        } catch (\Throwable) {
            throw ValidationException::withMessages(['smtp' => 'The mail service did not accept the test email. Check the host, port, encryption, username, password and sender address.']);
        }
        CompanyEmailSetting::where('company_id', $settings['company_id'])->where('revision', $settings['revision'])->update(['tested_at' => now()]);

        return $this->read($user, $settings['company_id']) + ['message' => 'Test email accepted by the mail service. Check your inbox and spam folder.'];
    }
}
