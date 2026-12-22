<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'team:admin';

    protected $description = 'Create an admin login, or reset the password of an existing one';

    public function handle(): int
    {
        $data = [
            'name' => $this->ask('Name'),
            'email' => Str::lower((string) $this->ask('Email')),
            'password' => $this->secret('Password (at least 8 characters, hidden while you type)'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'max:80'],
            'email' => ['required', 'email'],
            'password' => ['required', 'min:8'],
        ]);

        if ($validator->fails()) {
            collect($validator->errors()->all())->each(fn ($message) => $this->error($message));

            return self::FAILURE;
        }

        User::updateOrCreate(['email' => $data['email']], [...$data, 'is_admin' => true, 'is_active' => true]);
        $this->info("Done. Log in with {$data['email']}.");

        return self::SUCCESS;
    }
}
