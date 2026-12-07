<?php

namespace App\Console\Commands;

use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class InitializeOfficeAdmin extends Command
{
    protected $signature = 'office:initialize';

    protected $description = 'Create the first office administrator on a fresh desktop-enabled installation';

    public function handle(): int
    {
        if (! config('desktop.enabled')) {
            $this->error('Enable DESKTOP_ENABLED before initializing an office server.');

            return self::FAILURE;
        }

        if (User::withTrashed()->exists()) {
            $this->error('Users already exist. Initialization cannot overwrite an existing installation.');

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Run this command interactively to enter the administrator password securely.');

            return self::FAILURE;
        }

        $name = $this->ask('Administrator name');
        $email = $this->ask('Administrator email');
        $password = $this->secret('Administrator password (at least 16 characters)');
        $confirmation = $this->secret('Confirm administrator password');
        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:16', 'max:72', 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $password) {
            app(RolesAndPermissionsSeeder::class)->run();
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'status' => UserStatus::Active,
            ]);
            $user->forceFill(['email_verified_at' => now(), 'last_password_changed_at' => now()])->save();
            $user->assignRole('super_admin');
        });

        $this->info('Office administrator created. Sign in to create and activate the organization.');

        return self::SUCCESS;
    }
}
