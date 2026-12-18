<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('global.global_user')) {
            return;
        }

        $now = now();
        $defaultPassword = (string) env('ASSIST_DEV_ADMIN_PASSWORD', 'password');

        $users = [
            [
                'global_user_nama' => 'Jhustyn Herwana Putra',
                'global_user_username' => 'justyn@exp',
                'global_user_email' => 'justyn@exp',
                'global_user_role' => 'admin',
                'global_user_can_code' => true,
                'global_user_can_terminal' => true,
                'global_user_is_active' => true,
                'global_user_notes' => 'Admin Expressa Assist Dev (seeded via migration)',
            ],
            [
                'global_user_nama' => 'Super IT Dev',
                'global_user_username' => 'superit@richz.id',
                'global_user_email' => 'superit@richz.id',
                'global_user_role' => 'admin',
                'global_user_can_code' => true,
                'global_user_can_terminal' => true,
                'global_user_is_active' => true,
                'global_user_notes' => 'Super Admin Expressa Assist Dev (seeded via migration)',
            ],
        ];

        foreach ($users as $u) {
            $exists = DB::table('global.global_user')
                ->where('global_user_username', $u['global_user_username'])
                ->orWhere('global_user_email', $u['global_user_email'])
                ->exists();

            if (! $exists) {
                DB::table('global.global_user')->insert(array_merge($u, [
                    'global_user_password' => Hash::make($defaultPassword),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('global.global_user')) {
            return;
        }

        DB::table('global.global_user')
            ->whereIn('global_user_username', ['justyn@exp', 'superit@richz.id'])
            ->where('global_user_notes', 'like', '%seeded via migration%')
            ->delete();
    }
};
