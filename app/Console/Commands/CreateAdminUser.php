<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdminUser extends Command
{
    /**
     * @var string
     */
    protected $signature = 'clinic:create-admin {name} {email}';

    /**
     * @var string
     */
    protected $description = 'Create an administrator account for a new clinic installation';

    public function handle(): int
    {
        $data = [
            'name' => $this->argument('name'),
            'email' => $this->argument('email'),
            'password' => $this->secret('Password (at least 8 characters)'),
        ];

        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        User::create($data + ['role' => User::ADMIN_ROLE, 'status' => 'Active']);
        $this->info("Administrator {$data['email']} created.");

        return self::SUCCESS;
    }
}
