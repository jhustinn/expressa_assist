<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('global.agent_profiles')
            || ! Schema::hasTable('global.agent_mcp_endpoints')
            || ! Schema::hasTable('global.agent_skills')
        ) {
            return;
        }

        $now = now();

        $mcpsBySlug = [
            'logbook-pm' => [
                ['name' => 'Logbook Dev MCP (Tasklist, QC, GitHub)', 'endpoint_url' => 'https://log-dev.richz.id/mcp/logbook', 'scope_tag' => 'logbook-dev'],
                ['name' => 'Logbook Production MCP (Read/Review)', 'endpoint_url' => 'https://log2.richz.id/mcp/logbook', 'scope_tag' => 'logbook-prod'],
                ['name' => 'Browser QC MCP (Playwright / Live Screencast)', 'endpoint_url' => 'mcp://browser-qc', 'scope_tag' => 'browser-qc'],
                ['name' => 'GitHub Flow MCP (Branch, PR, Auto-Merge)', 'endpoint_url' => 'mcp://github', 'scope_tag' => 'github'],
            ],
            'logbook-programmer' => [
                ['name' => 'Logbook Dev MCP (Tasklist, QC, GitHub)', 'endpoint_url' => 'https://log-dev.richz.id/mcp/logbook', 'scope_tag' => 'logbook-dev'],
                ['name' => 'GitHub Flow MCP (Branch, PR, Auto-Merge)', 'endpoint_url' => 'mcp://github', 'scope_tag' => 'github'],
            ],
            'logbook-qc' => [
                ['name' => 'Logbook Dev MCP (Tasklist, QC, GitHub)', 'endpoint_url' => 'https://log-dev.richz.id/mcp/logbook', 'scope_tag' => 'logbook-dev'],
                ['name' => 'Browser QC MCP (Playwright / Live Screencast)', 'endpoint_url' => 'mcp://browser-qc', 'scope_tag' => 'browser-qc'],
                ['name' => 'GitHub Flow MCP (Branch, PR, Auto-Merge)', 'endpoint_url' => 'mcp://github', 'scope_tag' => 'github'],
            ],
            'crm-cs' => [
                ['name' => 'CRM V2 MCP (Ticket, Customer, Pipeline)', 'endpoint_url' => 'https://crm-dev.richz.id/mcp/crm', 'scope_tag' => 'crm'],
            ],
            'marketing-pm' => [
                ['name' => 'Marketing Agentic MCP (Campaign, WA, Content)', 'endpoint_url' => 'https://marketing.richz.id/mcp/marketing', 'scope_tag' => 'marketing'],
                ['name' => 'Browser QC MCP (Playwright / Live Screencast)', 'endpoint_url' => 'mcp://browser-qc', 'scope_tag' => 'browser-qc'],
            ],
            'marketing-copywriter' => [
                ['name' => 'Marketing Agentic MCP (Campaign, WA, Content)', 'endpoint_url' => 'https://marketing.richz.id/mcp/marketing', 'scope_tag' => 'marketing'],
            ],
            'richzspot-hrd' => [
                ['name' => 'RichzSPOT HRD MCP (Absensi, Cuti, KPI Divisi)', 'endpoint_url' => 'https://spot.richz.id/mcp/hrd', 'scope_tag' => 'hrd'],
            ],
        ];

        $skillsBySlug = [
            'logbook-pm' => [
                [
                    'skill_slug' => 'pm-task-decomposition',
                    'title' => 'Task Decomposition & Acceptance Criteria',
                    'source_type' => 'manual',
                    'instructions' => "Analisa deskripsi tasklist induk beserta seluruh lampiran spesifikasi (.md, gambar, PDF). Pecah pekerjaan menjadi 2-6 sub-tasklist teknis yang realistis (1-4 jam kerja per sub-task), pilih kode modul yang valid, dan WAJIB sertakan acceptance_criteria yang terukur agar bisa diverifikasi otomatis oleh AI QC.",
                ],
                [
                    'skill_slug' => 'pm-qc-gatekeeper',
                    'title' => 'QC-Gated Auto-Approve & Auto-Reject',
                    'source_type' => 'manual',
                    'instructions' => "Evaluasi setiap hasil AI QC secara objektif: jika PASS dengan skor >= 80 maka Auto-Approve dan izinkan Auto-Merge PR ke branch staging (jangan pernah auto-merge ke main). Jika FAIL, Auto-Reject dengan daftar temuan spesifik agar programmer memperbaiki (maksimal 3x retry otomatis, selebihnya eskalasi ke PM manusia).",
                ],
                [
                    'skill_slug' => 'pm-capacity-planning',
                    'title' => 'Workload & Shift Scheduling',
                    'source_type' => 'manual',
                    'instructions' => "Pertimbangkan beban task aktif tiap anggota tim dan jam shift kerja 08:00-17:00 WIB untuk manusia. Untuk AI Agent, pekerjaan dapat dijadwalkan berjalan 24/7 tanpa menunggu jam kerja.",
                ],
            ],
            'logbook-programmer' => [
                [
                    'skill_slug' => 'laravel-react-clean-architecture',
                    'title' => 'Laravel + Inertia React & Relational DB Standard',
                    'source_type' => 'manual',
                    'instructions' => "Ikuti konvensi Laravel 12 + Inertia React/TypeScript. Gunakan skema PostgreSQL relasional (hindari kolom JSON untuk tabel baru), wajib lindungi endpoint dengan RBAC & DataScopeService, serta validasi seluruh input request.",
                ],
                [
                    'skill_slug' => 'git-branch-and-pr-protocol',
                    'title' => 'Git Branching & PR to Staging Protocol',
                    'source_type' => 'manual',
                    'instructions' => "Selalu kerjakan task pada branch terisolasi ai/task-{kode} yang bercabang dari staging. Gunakan commit konvensional, buat Pull Request ke staging, dan DILARANG push atau merge langsung ke main.",
                ],
                [
                    'skill_slug' => 'pre-submit-self-qc',
                    'title' => 'Pre-Submit Self-QC & Approval Gate',
                    'source_type' => 'manual',
                    'instructions' => "Sebelum menandai [TASK_COMPLETE], jalankan lint/build/test serta Pre-Submit Self-QC untuk memastikan tidak ada syntax error, HTTP 500, atau console error. Untuk perubahan destruktif database/production, wajib berhenti dan minta [APPROVAL_REQUIRED].",
                ],
            ],
            'logbook-qc' => [
                [
                    'skill_slug' => 'qc-static-diff-review',
                    'title' => 'Static Code & Diff Audit (L1)',
                    'source_type' => 'manual',
                    'instructions' => "Periksa kesesuaian diff branch programmer terhadap deskripsi tasklist dan acceptance criteria. Cari potensi bug, edge case, kebocoran RBAC, dan kesalahan query/validasi. Laporkan temuan singkat dengan severity INFO/MEDIUM/HIGH.",
                ],
                [
                    'skill_slug' => 'qc-browser-e2e-verification',
                    'title' => 'Browser Staging E2E Verification (L2/L3)',
                    'source_type' => 'manual',
                    'instructions' => "Buka halaman target di staging, verifikasi tampilan UI, interaksi tombol/form, pastikan tidak ada console error maupun HTTP 4xx/5xx, ambil screenshot bukti, lalu akhiri dengan [QC_VERDICT: PASS|WARN|FAIL] dan [QC_SCORE: 0-100].",
                ],
            ],
            'crm-cs' => [
                [
                    'skill_slug' => 'crm-ticket-triage',
                    'title' => 'Customer Ticket Triage & Empathetic Response',
                    'source_type' => 'manual',
                    'instructions' => "Jawab pertanyaan pelanggan dengan bahasa Indonesia yang ramah, ringkas, dan akurat berdasarkan data proyek terkait di CRM V2. Klasifikasikan prioritas tiket (Low/Medium/High/Urgent) dan eskalasikan bug teknis ke tim engineering.",
                ],
            ],
            'marketing-pm' => [
                [
                    'skill_slug' => 'marketing-campaign-orchestration',
                    'title' => 'Campaign Brief & Multi-Agent QC',
                    'source_type' => 'manual',
                    'instructions' => "Susun objektif campaign, target audiens, dan KPI. Delegasikan riset pasar serta copywriting ke agent spesialis, lalu periksa kesesuaian brand voice dan CTA sebelum campaign dipublikasikan.",
                ],
            ],
            'marketing-copywriter' => [
                [
                    'skill_slug' => 'conversion-copywriting',
                    'title' => 'Multi-Channel Conversion Copywriting',
                    'source_type' => 'manual',
                    'instructions' => "Buat variasi copywriting yang tajam, jelas manfaatnya, memiliki hook kuat dan CTA spesifik untuk WhatsApp, landing page, dan media sosial sesuai target audiens campaign.",
                ],
            ],
            'richzspot-hrd' => [
                [
                    'skill_slug' => 'hrd-attendance-and-kpi-audit',
                    'title' => 'Attendance, Leave & Department KPI Analysis',
                    'source_type' => 'manual',
                    'instructions' => "Bantu analisa rekap absensi, keterlambatan, cuti, dan KPI per departemen/divisi di RichzSPOT. Patuhi batas privasi dan RBAC pengguna — hanya tampilkan data pegawai dalam lingkup wewenang peminta.",
                ],
            ],
        ];

        $agents = DB::table('global.agent_profiles')->get(['agent_profile_id', 'slug']);

        foreach ($agents as $agent) {
            $slug = (string) $agent->slug;
            $agentId = (int) $agent->agent_profile_id;

            foreach (($mcpsBySlug[$slug] ?? []) as $mcp) {
                $exists = DB::table('global.agent_mcp_endpoints')
                    ->where('agent_profile_id', $agentId)
                    ->where('endpoint_url', $mcp['endpoint_url'])
                    ->exists();

                if (! $exists) {
                    DB::table('global.agent_mcp_endpoints')->insert([
                        'agent_profile_id' => $agentId,
                        'name' => $mcp['name'],
                        'endpoint_url' => $mcp['endpoint_url'],
                        'auth_header_name' => 'Authorization',
                        'scope_tag' => $mcp['scope_tag'],
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            foreach (($skillsBySlug[$slug] ?? []) as $sk) {
                $exists = DB::table('global.agent_skills')
                    ->where('agent_profile_id', $agentId)
                    ->where('skill_slug', $sk['skill_slug'])
                    ->exists();

                if (! $exists) {
                    DB::table('global.agent_skills')->insert([
                        'agent_profile_id' => $agentId,
                        'skill_slug' => $sk['skill_slug'],
                        'title' => $sk['title'],
                        'instructions' => $sk['instructions'],
                        'source_type' => $sk['source_type'],
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Non-destructive rollback: keep user-managed agent MCPs and skills intact.
    }
};
