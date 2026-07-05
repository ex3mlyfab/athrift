<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('first_name')->nullable()->after('id');
            $table->string('middle_name')->nullable()->after('first_name');
            $table->string('last_name')->nullable()->after('middle_name');
            $table->string('ippis_no')->nullable()->after('email');
        });

        // Split existing names
        DB::table('users')->orderBy('id')->chunk(100, function ($users) {
            foreach ($users as $user) {
                if (! empty($user->name)) {
                    $parts = explode(' ', $user->name);
                    $first_name = array_shift($parts);
                    $last_name = count($parts) > 0 ? implode(' ', $parts) : $first_name; // Fallback

                    DB::table('users')
                        ->where('id', $user->id)
                        ->update([
                            'first_name' => $first_name,
                            'last_name' => $last_name,
                        ]);
                }
            }
        });

        // Make columns required and drop name
        Schema::table('users', function (Blueprint $table) {
            $table->string('first_name')->nullable(false)->change();
            $table->string('last_name')->nullable(false)->change();
            $table->dropColumn('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable()->after('id');
        });

        DB::table('users')->orderBy('id')->chunk(100, function ($users) {
            foreach ($users as $user) {
                $nameParts = array_filter([$user->first_name, $user->middle_name, $user->last_name]);
                DB::table('users')
                    ->where('id', $user->id)
                    ->update([
                        'name' => implode(' ', $nameParts),
                    ]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
            $table->dropColumn(['first_name', 'middle_name', 'last_name', 'ippis_no']);
        });
    }
};
