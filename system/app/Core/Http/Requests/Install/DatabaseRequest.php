<?php

declare(strict_types=1);

namespace App\Core\Http\Requests\Install;

use Illuminate\Foundation\Http\FormRequest;

class DatabaseRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_$-]+$/'],
            'username' => ['required', 'string', 'max:128', 'not_regex:/[\r\n\0]/'],
            'password' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n\0]/'],
        ];
    }

    /** @return array{host: string, port: int, database: string, username: string, password: string} */
    public function credentials(): array
    {
        return [
            'host' => $this->string('host')->toString(),
            'port' => $this->integer('port'),
            'database' => $this->string('database')->toString(),
            'username' => $this->string('username')->toString(),
            'password' => $this->string('password')->toString(),
        ];
    }
}
