<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('global.agent_profiles')) {
            return;
        }

        Schema::table('global.agent_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('global.agent_profiles', 'max_turns')) {
                $table->unsignedInteger('max_turns')->default(35);
            }
            if (! Schema::hasColumn('global.agent_profiles', 'run_budget_seconds')) {
                $table->unsignedInteger('run_budget_seconds')->default(480);
            }
        });

        // Set role-appropriate defaults on existing agents
        DB::table('global.agent_profiles')->where('agent_role', 'programmer')->update([
            'max_turns' => 35,
            'run_budget_seconds' => 480,
        ]);
        DB::table('global.agent_profiles')->where('agent_role', 'qc')->update([
            'max_turns' => 20,
            'run_budget_seconds' => 300,
        ]);
        DB::table('global.agent_profiles')->whereNotIn('agent_role', ['programmer', 'qc'])->update([
            'max_turns' => 15,
            'run_budget_seconds' => 240,
        ]);
    }

    public function down(): void
    {
        // Keep columns on rollback to avoid losing user-tuned limits
    }
};
