<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('global.agent_profiles')) {
            Schema::table('global.agent_profiles', function (Blueprint $table) {
                if (! Schema::hasColumn('global.agent_profiles', 'app_code')) {
                    $table->string('app_code', 60)->default('logbook')->index();
                }
                if (! Schema::hasColumn('global.agent_profiles', 'agent_role')) {
                    $table->string('agent_role', 60)->default('assistant')->index();
                }
                if (! Schema::hasColumn('global.agent_profiles', 'scope_type')) {
                    $table->string('scope_type', 40)->default('app');
                }
                if (! Schema::hasColumn('global.agent_profiles', 'scope_ref')) {
                    $table->string('scope_ref', 120)->nullable()->index();
                }
                if (! Schema::hasColumn('global.agent_profiles', 'schedule_mode')) {
                    $table->string('schedule_mode', 30)->default('24_7');
                }
                if (! Schema::hasColumn('global.agent_profiles', 'self_learning_enabled')) {
                    $table->boolean('self_learning_enabled')->default(true);
                }
            });
        }

        if (! Schema::hasTable('global.agent_mcp_endpoints')) {
            Schema::create('global.agent_mcp_endpoints', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('agent_profile_id')->index();
                $table->string('name', 140);
                $table->string('endpoint_url', 500);
                $table->string('auth_header_name', 80)->default('Authorization');
                $table->text('auth_token_encrypted')->nullable();
                $table->string('scope_tag', 80)->nullable()->index();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->foreign('agent_profile_id')
                    ->references('agent_profile_id')
                    ->on('global.agent_profiles')
                    ->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('global.agent_skills')) {
            Schema::create('global.agent_skills', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('agent_profile_id')->index();
                $table->string('skill_slug', 100);
                $table->string('title', 160);
                $table->text('instructions');
                $table->string('source_type', 30)->default('manual'); // manual, learned, imported
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['agent_profile_id', 'skill_slug']);
                $table->foreign('agent_profile_id')
                    ->references('agent_profile_id')
                    ->on('global.agent_profiles')
                    ->onDelete('cascade');
            });
        }

        // Seed starter multi-app agents (idempotent by slug)
        if (Schema::hasTable('global.agent_profiles')) {
            $now = now();
            $starters = [
                [
                    'slug' => 'logbook-pm',
                    'name' => 'Logbook AI PM',
                    'role_title' => 'AI Project Manager & Orchestrator',
                    'project_name' => 'Richz Logbook',
                    'app_code' => 'logbook',
                    'agent_role' => 'pm',
                    'scope_type' => 'app',
                    'scope_ref' => null,
                    'schedule_mode' => '24_7',
                    'model_default' => 'hermes-agent',
                    'system_prompt' => 'Kamu adalah AI Project Manager untuk Richz Logbook. Analisa tasklist & lampiran, pecah menjadi sub-tasklist terukur dengan acceptance criteria QC, pantau jadwal & beban tim, serta review hasil QC untuk keputusan ACC atau revisi.',
                ],
                [
                    'slug' => 'logbook-programmer',
                    'name' => 'Logbook AI Programmer',
                    'role_title' => 'Autonomous Fullstack Engineer',
                    'project_name' => 'Richz Logbook',
                    'app_code' => 'logbook',
                    'agent_role' => 'programmer',
                    'scope_type' => 'app',
                    'scope_ref' => null,
                    'schedule_mode' => '24_7',
                    'model_default' => 'hermes-agent',
                    'system_prompt' => 'Kamu adalah AI Programmer di Richz Logbook. Kerjakan tasklist pada branch ai/task-{kode}, patuhi konvensi repo, jalankan pre-submit self-QC, buat PR ke staging, dan jangan pernah push langsung ke main.',
                ],
                [
                    'slug' => 'logbook-qc',
                    'name' => 'Logbook AI QC',
                    'role_title' => 'Automated QA & Browser Verification Agent',
                    'project_name' => 'Richz Logbook',
                    'app_code' => 'logbook',
                    'agent_role' => 'qc',
                    'scope_type' => 'app',
                    'scope_ref' => null,
                    'schedule_mode' => '24_7',
                    'model_default' => 'hermes-agent',
                    'system_prompt' => 'Kamu adalah AI Quality Control untuk Richz Logbook. Periksa diff kode, verifikasi acceptance criteria di staging browser, catat temuan secara objektif dengan verdict PASS/WARN/FAIL dan skor 0-100.',
                ],
                [
                    'slug' => 'crm-cs',
                    'name' => 'CRM AI Customer Service',
                    'role_title' => '24/7 Customer Support & Ticket Triage Agent',
                    'project_name' => 'Richz CRM V2',
                    'app_code' => 'crm_v2',
                    'agent_role' => 'cs',
                    'scope_type' => 'project',
                    'scope_ref' => null,
                    'schedule_mode' => '24_7',
                    'model_default' => 'hermes-agent',
                    'system_prompt' => 'Kamu adalah AI Customer Service untuk CRM V2. Jawab pertanyaan pelanggan dengan sopan berdasarkan data proyek terkait, klasifikasikan tiket, dan eskalasikan kendala teknis ke tim terkait.',
                ],
                [
                    'slug' => 'marketing-pm',
                    'name' => 'Marketing AI PM',
                    'role_title' => 'Campaign Strategist & Marketing Orchestrator',
                    'project_name' => 'Marketing Agentic',
                    'app_code' => 'marketing_agentic',
                    'agent_role' => 'pm',
                    'scope_type' => 'app',
                    'scope_ref' => null,
                    'schedule_mode' => '24_7',
                    'model_default' => 'hermes-agent',
                    'system_prompt' => 'Kamu adalah AI PM Marketing. Susun strategi campaign, bagi pekerjaan ke agent Researcher & Copywriter, dan verifikasi kualitas konten sebelum tayang.',
                ],
                [
                    'slug' => 'marketing-copywriter',
                    'name' => 'Marketing AI Copywriter',
                    'role_title' => 'Multi-Channel Copywriter & Content Specialist',
                    'project_name' => 'Marketing Agentic',
                    'app_code' => 'marketing_agentic',
                    'agent_role' => 'copywriter',
                    'scope_type' => 'app',
                    'scope_ref' => null,
                    'schedule_mode' => '24_7',
                    'model_default' => 'hermes-agent',
                    'system_prompt' => 'Kamu adalah AI Copywriter untuk Marketing Agentic. Buat materi campaign persuasif, sesuai brand voice, dan siap uji A/B lintas channel.',
                ],
                [
                    'slug' => 'richzspot-hrd',
                    'name' => 'RichzSPOT AI HRD',
                    'role_title' => 'HR Operations & Attendance Assistant',
                    'project_name' => 'RichzSPOT',
                    'app_code' => 'richzspot',
                    'agent_role' => 'hrd',
                    'scope_type' => 'department',
                    'scope_ref' => null,
                    'schedule_mode' => '24_7',
                    'model_default' => 'hermes-agent',
                    'system_prompt' => 'Kamu adalah AI HRD untuk RichzSPOT. Bantu analisa kehadiran, cuti, KPI departemen/divisi, dan kebijakan HR sesuai RBAC pengguna.',
                ],
            ];

            foreach ($starters as $row) {
                $exists = DB::table('global.agent_profiles')->where('slug', $row['slug'])->exists();
                if (! $exists) {
                    DB::table('global.agent_profiles')->insert(array_merge([
                        'principal_partner' => 'Richz Ecosystem',
                        'workspace_path' => '',
                        'repository_url' => null,
                        'branch' => 'staging',
                        'status' => 'active',
                        'engine_platform' => 'Hermes / Expressa Assist',
                        'self_learning_enabled' => true,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $row));
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('global.agent_skills');
        Schema::dropIfExists('global.agent_mcp_endpoints');
    }
};
