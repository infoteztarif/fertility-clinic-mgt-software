<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;

Artisan::command('clinic:create-admin', function (): int {
    $data = [
        'name' => $this->ask('Full name'),
        'email' => $this->ask('Email'),
        'password' => $this->secret('Password (at least 8 characters)'),
    ];

    $validator = Validator::make($data, [
        'name' => 'required|string|max:255',
        'email' => 'required|email|unique:users,email',
        'password' => 'required|string|min:8',
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    User::create([...$data, 'role' => User::ROLES[0], 'status' => 'Active']);
    $this->info("Administrator {$data['email']} created.");

    return 0;
})->purpose('Create an administrator account');
