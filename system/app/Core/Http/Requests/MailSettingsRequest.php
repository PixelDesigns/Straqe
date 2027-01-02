<?php

declare(strict_types=1);

namespace App\Core\Http\Requests;

use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Foundation\Http\FormRequest;

class MailSettingsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', 'in:tls,starttls,none'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'from_address' => ['required', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:100'],
            // Every letter goes through it, the sign-in ones too: changing the server needs the person's password.
            'current_password' => $this->movesServer() ? ['required', 'string', 'current_password'] : ['nullable'],
        ];
    }

    private function movesServer(): bool
    {
        $settings = app(Settings::class);
        $host = $settings->string('mail.host');

        return $host !== '' && ($this->input('host') !== $host || Value::int($this->input('port')) !== $settings->integer('mail.port') || Value::string($this->input('username')) !== $settings->string('mail.username'));
    }
}
