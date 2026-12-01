<?php

namespace App\Http\Requests;

use App\Services\FinanceDocuments;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyEmailSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(FinanceDocuments::class)->canConfigure($this->user());
    }

    public function rules(): array
    {
        $rules = ['company_id' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0']];
        if ($this->is('*/email-settings/test')) {
            return $rules;
        }

        return $rules + ['enabled' => ['required', 'boolean'], 'host' => ['required', 'string', 'max:253', 'regex:/^[a-zA-Z0-9](?:[a-zA-Z0-9.-]*[a-zA-Z0-9])?$/'], 'port' => ['required', 'integer', Rule::in([465, 587, 2525])], 'encryption' => ['required', Rule::in(['tls', 'ssl'])], 'username' => ['required', 'string', 'max:255'], 'password' => ['nullable', 'string', 'max:1000'], 'clear_password' => ['sometimes', 'boolean'], 'from_address' => ['required', 'email:rfc', 'max:255'], 'from_name' => ['required', 'string', 'max:150']];
    }

    public function messages(): array
    {
        return ['host.regex' => 'Enter the SMTP hostname without a protocol or path.', 'port.in' => 'Use SMTP port 465, 587 or 2525.', 'revision.required' => 'Reopen Email settings before saving.'];
    }
}
