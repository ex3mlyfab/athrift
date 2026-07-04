<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ManualTestSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password');

        // Create a regular Admin
        $admin = User::firstOrCreate(
            ['email' => 'staff@athrift.local'],
            [
                'name' => 'John Staff',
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
                'name' => 'Jane Officer',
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
            ['name' => 'Alice Member', 'email' => 'alice@athrift.local'],
            ['name' => 'Bob Member', 'email' => 'bob@athrift.local'],
            ['name' => 'Charlie Member', 'email' => 'charlie@athrift.local'],
        ];

        foreach ($members as $mData) {
            $member = User::firstOrCreate(
                ['email' => $mData['email']],
                [
                    'name' => $mData['name'],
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

        $this->command->info('Manual test users seeded successfully!');
        $this->command->info('--------------------------------------');
        $this->command->info('Admins: staff@athrift.local, loanofficer@athrift.local (Password: password)');
        $this->command->info('Members: alice@athrift.local, bob@athrift.local, charlie@athrift.local (Password: password)');
    }
}
