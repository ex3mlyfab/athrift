<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\Concerns\ReportsProgress;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ManualTestSeeder extends Seeder
{
    use ReportsProgress;

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->consoleCommand()?->warn('ManualTestSeeder is disabled in production.');

            return;
        }

        $password = Hash::make('password');

        // Create a regular Admin
        $admin = User::firstOrCreate(
            ['email' => 'staff@athrift.local'],
            [
                'first_name' => 'John',
                'last_name' => 'Staff',
                'password' => $password,
                'type' => 'admin',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );
        $adminRole = Role::where('name', 'admin')->first();
        if ($adminRole && ! $admin->roles()->where('role_id', $adminRole->id)->exists()) {
            $admin->roles()->attach($adminRole->id, ['assigned_at' => now()]);
        }

        // Create a Loan Officer
        $officer = User::firstOrCreate(
            ['email' => 'loanofficer@athrift.local'],
            [
                'first_name' => 'Jane',
                'last_name' => 'Officer',
                'password' => $password,
                'type' => 'admin',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );
        $officerRole = Role::where('name', 'loan_officer')->first();
        if ($officerRole && ! $officer->roles()->where('role_id', $officerRole->id)->exists()) {
            $officer->roles()->attach($officerRole->id, ['assigned_at' => now()]);
        }

        // Create Members
        $memberRole = Role::where('name', 'member')->first();

        $members = [
            ['first_name' => 'Alice', 'last_name' => 'Member', 'email' => 'alice@athrift.local'],
            ['first_name' => 'Bob', 'last_name' => 'Member', 'email' => 'bob@athrift.local'],
            ['first_name' => 'Charlie', 'last_name' => 'Member', 'email' => 'charlie@athrift.local'],
        ];

        foreach ($members as $mData) {
            $member = User::firstOrCreate(
                ['email' => $mData['email']],
                [
                    'first_name' => $mData['first_name'],
                    'last_name' => $mData['last_name'],
                    'password' => $password,
                    'type' => 'member',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ]
            );

            if ($memberRole && ! $member->roles()->where('role_id', $memberRole->id)->exists()) {
                $member->roles()->attach($memberRole->id, ['assigned_at' => now()]);
            }
        }

        $this->consoleCommand()?->info('Manual test users seeded successfully!');
        $this->consoleCommand()?->info('--------------------------------------');
        $this->consoleCommand()?->info('Admins: staff@athrift.local, loanofficer@athrift.local (Password: password)');
        $this->consoleCommand()?->info('Members: alice@athrift.local, bob@athrift.local, charlie@athrift.local (Password: password)');
    }
}
