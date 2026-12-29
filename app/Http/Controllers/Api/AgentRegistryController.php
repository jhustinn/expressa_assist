<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgentMcpEndpoint;
use App\Models\AgentProfile;
use App\Models\AgentSkill;
use App\Services\HermesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Throwable;

class AgentRegistryController extends Controller
{
    public function __construct(
        private readonly HermesService $hermes,
    ) {}

    /**
     * GET /agent-registry — Inertia Management UI for Multi-App Master Agent Registry.
     */
    public function page(Request $request): InertiaResponse
    {
        $agents = AgentProfile::query()
            ->with(['skills', 'mcpEndpoints'])
            ->orderBy('app_code')
            ->orderBy('agent_role')
            ->orderBy('name')
            ->get()
            ->map(fn (AgentProfile $a): array => $this->serializeAgent($a))
            ->values()
            ->all();

        return Inertia::render('Agent/Registry', [
            'initialAgents' => $agents,
            'appOptions' => [
                ['code' => 'logbook', 'label' => 'Logbook'],
                ['code' => 'crm_v2', 'label' => 'CRM V2'],
                ['code' => 'marketing_agentic', 'label' => 'Marketing Agentic'],
                ['code' => 'richzspot', 'label' => 'RichzSPOT'],
                ['code' => 'global', 'label' => 'Global / Cross-App'],
            ],
            'roleOptions' => [
                ['code' => 'pm', 'label' => 'AI PM / Orchestrator'],
                ['code' => 'programmer', 'label' => 'AI Programmer'],
                ['code' => 'qc', 'label' => 'AI QC / QA'],
                ['code' => 'cs', 'label' => 'AI Customer Service'],
                ['code' => 'hrd', 'label' => 'AI HRD'],
                ['code' => 'copywriter', 'label' => 'AI Copywriter'],
                ['code' => 'researcher', 'label' => 'AI Researcher'],
                ['code' => 'assistant', 'label' => 'General Assistant'],
            ],
        ]);
    }

    /**
     * GET /v1/agents — list agents (filterable by app_code, agent_role, scope_ref, active_only).
     */
    public function index(Request $request): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $query = AgentProfile::query()->with(['skills', 'mcpEndpoints']);

        if ($request->filled('app_code') && Schema::hasColumn('global.agent_profiles', 'app_code')) {
            $query->where('app_code', trim((string) $request->query('app_code')));
        }
        if ($request->filled('agent_role') && Schema::hasColumn('global.agent_profiles', 'agent_role')) {
            $query->where('agent_role', trim((string) $request->query('agent_role')));
        }
        if ($request->filled('scope_ref') && Schema::hasColumn('global.agent_profiles', 'scope_ref')) {
            $query->where('scope_ref', trim((string) $request->query('scope_ref')));
        }
        if ($request->boolean('active_only', false)) {
            $query->where('is_active', true);
        }

        $agents = $query
            ->orderBy('app_code')
            ->orderBy('agent_role')
            ->orderBy('name')
            ->get()
            ->map(fn (AgentProfile $a): array => $this->serializeAgent($a))
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'count' => count($agents),
            'agents' => $agents,
        ]);
    }

    /**
     * GET /v1/agents/{slug}
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $agent = AgentProfile::query()
            ->with(['skills', 'mcpEndpoints'])
            ->where('slug', trim($slug))
            ->first();

        if (! $agent) {
            return response()->json(['ok' => false, 'message' => 'Agent tidak ditemukan.'], 404);
        }

        return response()->json([
            'ok' => true,
            'agent' => $this->serializeAgent($agent),
        ]);
    }

    /**
     * POST /v1/agents
     */
    public function store(Request $request): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9\-_]*$/'],
            'name' => ['required', 'string', 'max:160'],
            'role_title' => ['nullable', 'string', 'max:200'],
            'project_name' => ['nullable', 'string', 'max:200'],
            'app_code' => ['required', 'string', 'max:60'],
            'agent_role' => ['required', 'string', 'max:60'],
            'scope_type' => ['nullable', 'string', 'in:app,project,department,division'],
            'scope_ref' => ['nullable', 'string', 'max:120'],
            'schedule_mode' => ['nullable', 'string', 'in:24_7,shift,manual'],
            'max_turns' => ['nullable', 'integer', 'min:1', 'max:80'],
            'run_budget_seconds' => ['nullable', 'integer', 'min:30', 'max:1800'],
            'model_default' => ['nullable', 'string', 'max:120'],
            'system_prompt' => ['nullable', 'string', 'max:20000'],
            'self_learning_enabled' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (AgentProfile::query()->where('slug', $validated['slug'])->exists()) {
            return response()->json(['ok' => false, 'message' => 'Slug agent sudah digunakan.'], 422);
        }

        $agent = AgentProfile::query()->create([
            'slug' => $validated['slug'],
            'name' => $validated['name'],
            'role_title' => $validated['role_title'] ?? ucfirst($validated['agent_role']).' Agent',
            'project_name' => $validated['project_name'] ?? strtoupper($validated['app_code']),
            'principal_partner' => 'Richz Ecosystem',
            'workspace_path' => '',
            'branch' => 'staging',
            'app_code' => $validated['app_code'],
            'agent_role' => $validated['agent_role'],
            'scope_type' => $validated['scope_type'] ?? 'app',
            'scope_ref' => $validated['scope_ref'] ?? null,
            'schedule_mode' => $validated['schedule_mode'] ?? '24_7',
            'max_turns' => (int) ($validated['max_turns'] ?? ($validated['agent_role'] === 'programmer' ? 35 : 20)),
            'run_budget_seconds' => (int) ($validated['run_budget_seconds'] ?? ($validated['agent_role'] === 'programmer' ? 480 : 300)),
            'model_default' => $validated['model_default'] ?: 'hermes-agent',
            'system_prompt' => $validated['system_prompt'] ?? null,
            'status' => 'active',
            'engine_platform' => 'Hermes / Expressa Assist',
            'self_learning_enabled' => (bool) ($validated['self_learning_enabled'] ?? true),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $agent->load(['skills', 'mcpEndpoints']);

        return response()->json([
            'ok' => true,
            'agent' => $this->serializeAgent($agent),
        ], 201);
    }

    /**
     * PUT /v1/agents/{slug}
     */
    public function update(Request $request, string $slug): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $agent = AgentProfile::query()->where('slug', trim($slug))->first();
        if (! $agent) {
            return response()->json(['ok' => false, 'message' => 'Agent tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'role_title' => ['nullable', 'string', 'max:200'],
            'project_name' => ['nullable', 'string', 'max:200'],
            'app_code' => ['sometimes', 'required', 'string', 'max:60'],
            'agent_role' => ['sometimes', 'required', 'string', 'max:60'],
            'scope_type' => ['nullable', 'string', 'in:app,project,department,division'],
            'scope_ref' => ['nullable', 'string', 'max:120'],
            'schedule_mode' => ['nullable', 'string', 'in:24_7,shift,manual'],
            'max_turns' => ['nullable', 'integer', 'min:1', 'max:80'],
            'run_budget_seconds' => ['nullable', 'integer', 'min:30', 'max:1800'],
            'model_default' => ['nullable', 'string', 'max:120'],
            'system_prompt' => ['nullable', 'string', 'max:20000'],
            'self_learning_enabled' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $agent->fill($validated)->save();
        $agent->load(['skills', 'mcpEndpoints']);

        return response()->json([
            'ok' => true,
            'agent' => $this->serializeAgent($agent),
        ]);
    }

    /**
     * DELETE /v1/agents/{slug}
     */
    public function destroy(Request $request, string $slug): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $agent = AgentProfile::query()->where('slug', trim($slug))->first();
        if (! $agent) {
            return response()->json(['ok' => false, 'message' => 'Agent tidak ditemukan.'], 404);
        }

        $agent->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * POST /v1/agents/{slug}/skills — add or update a skill (manual or self-learned).
     */
    public function upsertSkill(Request $request, string $slug): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $agent = AgentProfile::query()->where('slug', trim($slug))->first();
        if (! $agent) {
            return response()->json(['ok' => false, 'message' => 'Agent tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'skill_slug' => ['nullable', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:160'],
            'instructions' => ['required', 'string', 'max:10000'],
            'source_type' => ['nullable', 'string', 'in:manual,learned,imported'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $skillSlug = trim((string) ($validated['skill_slug'] ?? ''));
        if ($skillSlug === '') {
            $skillSlug = Str::slug($validated['title']);
        }

        $skill = AgentSkill::query()->updateOrCreate(
            [
                'agent_profile_id' => $agent->agent_profile_id,
                'skill_slug' => $skillSlug,
            ],
            [
                'title' => $validated['title'],
                'instructions' => $validated['instructions'],
                'source_type' => $validated['source_type'] ?? 'manual',
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ],
        );

        return response()->json([
            'ok' => true,
            'skill' => $skill,
        ], 201);
    }

    /**
     * DELETE /v1/agents/{slug}/skills/{skillId}
     */
    public function deleteSkill(Request $request, string $slug, int $skillId): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $agent = AgentProfile::query()->where('slug', trim($slug))->first();
        if (! $agent) {
            return response()->json(['ok' => false, 'message' => 'Agent tidak ditemukan.'], 404);
        }

        AgentSkill::query()
            ->where('agent_profile_id', $agent->agent_profile_id)
            ->where('id', $skillId)
            ->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * POST /v1/agents/{slug}/mcp-endpoints — attach an App MCP Endpoint to this agent.
     */
    public function storeMcpEndpoint(Request $request, string $slug): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $agent = AgentProfile::query()->where('slug', trim($slug))->first();
        if (! $agent) {
            return response()->json(['ok' => false, 'message' => 'Agent tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'endpoint_url' => ['required', 'url', 'max:500'],
            'auth_header_name' => ['nullable', 'string', 'max:80'],
            'auth_token' => ['nullable', 'string', 'max:1000'],
            'scope_tag' => ['nullable', 'string', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $endpoint = new AgentMcpEndpoint([
            'agent_profile_id' => $agent->agent_profile_id,
            'name' => $validated['name'],
            'endpoint_url' => $validated['endpoint_url'],
            'auth_header_name' => $validated['auth_header_name'] ?: 'Authorization',
            'scope_tag' => $validated['scope_tag'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);
        if (! empty($validated['auth_token'])) {
            $endpoint->setPlainToken($validated['auth_token']);
        }
        $endpoint->save();

        return response()->json([
            'ok' => true,
            'endpoint' => $this->serializeEndpoint($endpoint),
        ], 201);
    }

    /**
     * DELETE /v1/agents/{slug}/mcp-endpoints/{endpointId}
     */
    public function deleteMcpEndpoint(Request $request, string $slug, int $endpointId): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $agent = AgentProfile::query()->where('slug', trim($slug))->first();
        if (! $agent) {
            return response()->json(['ok' => false, 'message' => 'Agent tidak ditemukan.'], 404);
        }

        AgentMcpEndpoint::query()
            ->where('agent_profile_id', $agent->agent_profile_id)
            ->where('id', $endpointId)
            ->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * GET /v1/agents/catalog/mcps — auto-list all MCP servers (installed Hermes + catalog + Richz App presets).
     */
    public function mcpCatalog(Request $request): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $items = $this->buildRichzMcpPresets();

        // Merge installed Hermes MCP servers
        try {
            foreach ($this->hermes->getMcpServers('default') as $srv) {
                if (! is_array($srv)) {
                    continue;
                }
                $name = trim((string) ($srv['name'] ?? $srv['id'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $url = trim((string) ($srv['url'] ?? $srv['endpoint'] ?? ('mcp://'.$name)));
                $items[] = [
                    'id' => 'hermes-srv-'.Str::slug($name),
                    'name' => $name.' (Hermes Installed)',
                    'endpoint_url' => $url,
                    'scope_tag' => Str::slug($name),
                    'app_code' => 'global',
                    'recommended_roles' => ['pm', 'programmer', 'qc', 'assistant'],
                    'source' => 'hermes_installed',
                    'description' => (string) ($srv['description'] ?? 'MCP Server terpasang di Hermes Gateway'),
                ];
            }
        } catch (Throwable) {
            // Ignore if native Hermes API offline
        }

        // Merge Hermes Official MCP catalog
        try {
            $catalog = $this->hermes->getMcpCatalog('default');
            foreach (($catalog['entries'] ?? []) as $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                $name = trim((string) ($entry['name'] ?? $entry['id'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $items[] = [
                    'id' => 'hermes-cat-'.Str::slug($name),
                    'name' => $name,
                    'endpoint_url' => trim((string) ($entry['url'] ?? ('mcp://'.Str::slug($name)))),
                    'scope_tag' => Str::slug($name),
                    'app_code' => 'global',
                    'recommended_roles' => ['programmer', 'qc', 'researcher'],
                    'source' => 'hermes_catalog',
                    'description' => (string) ($entry['description'] ?? 'Official Hermes MCP Catalog'),
                ];
            }
        } catch (Throwable) {
            // Ignore
        }

        return response()->json([
            'ok' => true,
            'count' => count($items),
            'mcps' => $items,
        ]);
    }

    /**
     * POST /v1/agents/{slug}/mcp-endpoints/auto-assign — 1-click assign recommended MCPs based on agent app_code & role.
     */
    public function autoAssignMcps(Request $request, string $slug): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $agent = AgentProfile::query()->where('slug', trim($slug))->first();
        if (! $agent) {
            return response()->json(['ok' => false, 'message' => 'Agent tidak ditemukan.'], 404);
        }

        $presets = $this->buildRichzMcpPresets();
        $added = 0;

        foreach ($presets as $p) {
            $appMatch = $p['app_code'] === 'global' || $p['app_code'] === ($agent->app_code ?? 'logbook');
            $roleMatch = in_array($agent->agent_role ?? 'assistant', $p['recommended_roles'], true);
            if (! $appMatch || ! $roleMatch) {
                continue;
            }

            $exists = AgentMcpEndpoint::query()
                ->where('agent_profile_id', $agent->agent_profile_id)
                ->where('endpoint_url', $p['endpoint_url'])
                ->exists();

            if (! $exists) {
                AgentMcpEndpoint::query()->create([
                    'agent_profile_id' => $agent->agent_profile_id,
                    'name' => $p['name'],
                    'endpoint_url' => $p['endpoint_url'],
                    'auth_header_name' => 'Authorization',
                    'scope_tag' => $p['scope_tag'],
                    'is_active' => true,
                ]);
                $added++;
            }
        }

        return response()->json([
            'ok' => true,
            'added' => $added,
            'message' => $added > 0
                ? "{$added} MCP rekomendasi untuk {$agent->app_code} ({$agent->agent_role}) berhasil dihubungkan."
                : 'Semua MCP rekomendasi untuk role ini sudah terhubung.',
        ]);
    }

    /**
     * GET /v1/agents/catalog/skills — auto-list local Hermes skills + official hub + viral AI skill repos.
     */
    public function skillCatalog(Request $request): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $localSkills = [];
        try {
            foreach ($this->hermes->getSkills('default') as $sk) {
                if (! is_array($sk)) {
                    continue;
                }
                $name = trim((string) ($sk['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $localSkills[] = [
                    'skill_slug' => Str::slug($name),
                    'title' => (string) ($sk['title'] ?? $name),
                    'description' => (string) ($sk['description'] ?? ''),
                    'instructions' => (string) ($sk['content'] ?? $sk['description'] ?? $name),
                    'source' => 'hermes_local',
                ];
            }
        } catch (Throwable) {
            // Ignore
        }

        $viralRepos = [
            [
                'name' => 'Anthropic Official Agent Skills',
                'repo' => 'anthropics/skills',
                'url' => 'https://github.com/anthropics/skills',
                'description' => 'Skill resmi Anthropic (frontend-design, webapp-testing, mcp-builder, pdf, docx, xlsx).',
            ],
            [
                'name' => 'Vercel Engineering Agent Skills',
                'repo' => 'vercel-labs/agent-skills',
                'url' => 'https://github.com/vercel-labs/agent-skills',
                'description' => 'Skill viral Vercel (react-best-practices, web-design-guidelines, composition-patterns).',
            ],
            [
                'name' => 'Superpowers (TDD, Planning, Debugging)',
                'repo' => 'obra/superpowers',
                'url' => 'https://github.com/obra/superpowers',
                'description' => 'Skill engineering viral: systematic-debugging, brainstorming, writing-plans, code-review.',
            ],
            [
                'name' => 'Richz Logbook Internal Skills',
                'repo' => 'kanzaki-jun7/logbook-laravel',
                'url' => 'https://github.com/kanzaki-jun7/logbook-laravel',
                'description' => 'Skill internal Laravel, Inertia React, Tailwind, Horizon, Echo & Testing Best Practices.',
            ],
        ];

        return response()->json([
            'ok' => true,
            'local_skills' => $localSkills,
            'viral_sources' => $viralRepos,
        ]);
    }

    /**
     * POST /v1/agents/catalog/skills/scrape — scrape SKILL.md list from a GitHub repo URL or direct SKILL.md / web URL.
     */
    public function scrapeSkills(Request $request): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'source_url' => ['required', 'url', 'max:500'],
        ]);

        $url = trim($validated['source_url']);

        // Case 1: GitHub Repository URL -> discover all SKILL.md files via GitHub Trees API
        if (preg_match('#^https?://github\.com/([^/]+)/([^/?\#]+)#i', $url, $m) === 1 && ! str_contains($url, '/blob/')) {
            $owner = $m[1];
            $repo = preg_replace('/\.git$/i', '', $m[2]);

            $headers = [
                'Accept' => 'application/vnd.github+json',
                'User-Agent' => 'Expressa-Assist-SkillScraper',
            ];
            $ghToken = trim((string) env('GITHUB_TOKEN', ''));
            if ($ghToken !== '') {
                $headers['Authorization'] = 'Bearer '.$ghToken;
            }

            try {
                $treeRes = Http::withHeaders($headers)
                    ->withoutVerifying()
                    ->timeout(20)
                    ->get("https://api.github.com/repos/{$owner}/{$repo}/git/trees/HEAD?recursive=1");

                if (! $treeRes->successful()) {
                    return response()->json([
                        'ok' => false,
                        'message' => "Gagal membaca repo {$owner}/{$repo} (HTTP {$treeRes->status()}). Pastikan repo publik atau GITHUB_TOKEN aktif.",
                    ], 422);
                }

                $discovered = [];
                foreach ((array) $treeRes->json('tree', []) as $node) {
                    if (($node['type'] ?? '') !== 'blob') {
                        continue;
                    }
                    $path = (string) ($node['path'] ?? '');
                    if (! preg_match('#(^|/)SKILL\.md$#i', $path)) {
                        continue;
                    }

                    $folderName = basename(dirname($path));
                    if ($folderName === '.' || $folderName === '') {
                        $folderName = $repo;
                    }

                    $discovered[] = [
                        'skill_slug' => Str::slug($folderName),
                        'title' => Str::headline($folderName),
                        'path' => $path,
                        'raw_url' => "https://raw.githubusercontent.com/{$owner}/{$repo}/HEAD/{$path}",
                        'source_repo' => "{$owner}/{$repo}",
                    ];

                    if (count($discovered) >= 40) {
                        break;
                    }
                }

                return response()->json([
                    'ok' => true,
                    'mode' => 'github_repo',
                    'source' => "{$owner}/{$repo}",
                    'count' => count($discovered),
                    'skills' => $discovered,
                ]);
            } catch (Throwable $e) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Gagal scrape GitHub repo: '.$e->getMessage(),
                ], 502);
            }
        }

        // Case 2: Direct SKILL.md, GitHub blob URL, or Web page URL
        $fetchUrl = $url;
        if (preg_match('#^https?://github\.com/([^/]+)/([^/]+)/blob/([^/]+)/(.+)$#i', $url, $bm) === 1) {
            $fetchUrl = "https://raw.githubusercontent.com/{$bm[1]}/{$bm[2]}/{$bm[3]}/{$bm[4]}";
        }

        try {
            $res = Http::withHeaders(['User-Agent' => 'Expressa-Assist-SkillScraper'])
                ->withoutVerifying()
                ->timeout(20)
                ->get($fetchUrl);

            if (! $res->successful()) {
                return response()->json([
                    'ok' => false,
                    'message' => "Gagal mengambil konten dari URL (HTTP {$res->status()}).",
                ], 422);
            }

            $parsed = $this->parseSkillDocument((string) $res->body(), $fetchUrl);

            return response()->json([
                'ok' => true,
                'mode' => 'single_url',
                'source' => $fetchUrl,
                'count' => 1,
                'skills' => [$parsed],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Gagal scrape URL: '.$e->getMessage(),
            ], 502);
        }
    }

    /**
     * POST /v1/agents/{slug}/skills/import-url — fetch raw SKILL.md from URL & attach directly to agent.
     */
    public function importSkillFromUrl(Request $request, string $slug): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $agent = AgentProfile::query()->where('slug', trim($slug))->first();
        if (! $agent) {
            return response()->json(['ok' => false, 'message' => 'Agent tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'raw_url' => ['required', 'url', 'max:500'],
            'title' => ['nullable', 'string', 'max:160'],
            'skill_slug' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $res = Http::withHeaders(['User-Agent' => 'Expressa-Assist-SkillScraper'])
                ->withoutVerifying()
                ->timeout(20)
                ->get($validated['raw_url']);

            if (! $res->successful()) {
                return response()->json([
                    'ok' => false,
                    'message' => "Gagal mengunduh skill (HTTP {$res->status()}).",
                ], 422);
            }

            $parsed = $this->parseSkillDocument((string) $res->body(), $validated['raw_url']);
            $finalSlug = trim((string) ($validated['skill_slug'] ?? '')) ?: $parsed['skill_slug'];
            $finalTitle = trim((string) ($validated['title'] ?? '')) ?: $parsed['title'];

            $skill = AgentSkill::query()->updateOrCreate(
                [
                    'agent_profile_id' => $agent->agent_profile_id,
                    'skill_slug' => $finalSlug,
                ],
                [
                    'title' => $finalTitle,
                    'instructions' => mb_substr($parsed['instructions'], 0, 9800),
                    'source_type' => 'imported',
                    'is_active' => true,
                ],
            );

            return response()->json([
                'ok' => true,
                'skill' => $skill,
            ], 201);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Gagal mengimpor skill: '.$e->getMessage(),
            ], 502);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildRichzMcpPresets(): array
    {
        return [
            [
                'id' => 'preset-logbook-dev',
                'name' => 'Logbook Dev MCP (Tasklist, QC, GitHub)',
                'endpoint_url' => 'https://log-dev.richz.id/mcp/logbook',
                'scope_tag' => 'logbook-dev',
                'app_code' => 'logbook',
                'recommended_roles' => ['pm', 'programmer', 'qc'],
                'source' => 'richz_preset',
                'description' => 'Akses tasklist, modul, jadwal tim, GitHub PR, dan AI QC pada staging log-dev.richz.id.',
            ],
            [
                'id' => 'preset-logbook-prod',
                'name' => 'Logbook Production MCP (Read/Review)',
                'endpoint_url' => 'https://log2.richz.id/mcp/logbook',
                'scope_tag' => 'logbook-prod',
                'app_code' => 'logbook',
                'recommended_roles' => ['pm'],
                'source' => 'richz_preset',
                'description' => 'Akses data produksi log2.richz.id untuk analisa PM & KPI tim.',
            ],
            [
                'id' => 'preset-browser-qc',
                'name' => 'Browser QC MCP (Playwright / Live Screencast)',
                'endpoint_url' => 'mcp://browser-qc',
                'scope_tag' => 'browser-qc',
                'app_code' => 'global',
                'recommended_roles' => ['qc', 'pm'],
                'source' => 'richz_preset',
                'description' => 'Verifikasi UI halaman web, klik/form testing, dan screenshot bukti otomatis.',
            ],
            [
                'id' => 'preset-github-flow',
                'name' => 'GitHub Flow MCP (Branch, PR, Auto-Merge)',
                'endpoint_url' => 'mcp://github',
                'scope_tag' => 'github',
                'app_code' => 'global',
                'recommended_roles' => ['pm', 'programmer', 'qc'],
                'source' => 'richz_preset',
                'description' => 'Kelola branch ai/task-{kode}, diff review, buat PR ke staging, dan QC-gated auto-merge.',
            ],
            [
                'id' => 'preset-crm-v2',
                'name' => 'CRM V2 MCP (Ticket, Customer, Pipeline)',
                'endpoint_url' => 'https://crm-dev.richz.id/mcp/crm',
                'scope_tag' => 'crm',
                'app_code' => 'crm_v2',
                'recommended_roles' => ['cs', 'pm'],
                'source' => 'richz_preset',
                'description' => 'Akses tiket pelanggan, status layanan, dan knowledge base CRM V2.',
            ],
            [
                'id' => 'preset-marketing-agentic',
                'name' => 'Marketing Agentic MCP (Campaign, WA, Content)',
                'endpoint_url' => 'https://marketing.richz.id/mcp/marketing',
                'scope_tag' => 'marketing',
                'app_code' => 'marketing_agentic',
                'recommended_roles' => ['pm', 'copywriter', 'researcher'],
                'source' => 'richz_preset',
                'description' => 'Kelola campaign, riset pasar, konten copywriting, dan integrasi WA marketing.',
            ],
            [
                'id' => 'preset-richzspot-hrd',
                'name' => 'RichzSPOT HRD MCP (Absensi, Cuti, KPI Divisi)',
                'endpoint_url' => 'https://spot.richz.id/mcp/hrd',
                'scope_tag' => 'hrd',
                'app_code' => 'richzspot',
                'recommended_roles' => ['hrd', 'pm'],
                'source' => 'richz_preset',
                'description' => 'Akses data kehadiran, pengajuan cuti, dan evaluasi KPI per departemen/divisi.',
            ],
        ];
    }

    /**
     * Parse YAML frontmatter + markdown body (or HTML fallback) from a SKILL.md / web URL.
     *
     * @return array{skill_slug: string, title: string, instructions: string, raw_url: string}
     */
    private function parseSkillDocument(string $rawBody, string $url): array
    {
        $text = trim($rawBody);
        $title = '';
        $slug = '';

        // Strip HTML if a web page was scraped
        if (str_contains(strtolower(mb_substr($text, 0, 300)), '<html') || str_contains(strtolower(mb_substr($text, 0, 300)), '<!doctype')) {
            if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $text, $tm) === 1) {
                $title = trim(html_entity_decode(strip_tags($tm[1])));
            }
            $text = preg_replace('/<(script|style|nav|footer|header)[^>]*>[\s\S]*?<\/\1>/i', ' ', $text) ?? $text;
            $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($text))) ?? '');
        } elseif (preg_match('/^---\s*\R([\s\S]*?)\R---\s*\R?([\s\S]*)$/', $text, $fm) === 1) {
            $frontmatter = $fm[1];
            $body = trim($fm[2]);
            if (preg_match('/^name:\s*(.+)$/mi', $frontmatter, $nm) === 1) {
                $slug = Str::slug(trim($nm[1], " \t\r\n\"'"));
                $title = Str::headline($slug);
            }
            if (preg_match('/^description:\s*(.+)$/mi', $frontmatter, $dm) === 1) {
                $desc = trim($dm[1], " \t\r\n\"'");
                $body = ($desc !== '' ? "Ringkasan: {$desc}\n\n" : '').$body;
            }
            $text = trim($body);
        }

        if ($title === '') {
            if (preg_match('/^#\s+(.+)$/m', $text, $hm) === 1) {
                $title = trim($hm[1]);
            } else {
                $pathPart = basename(dirname((string) parse_url($url, PHP_URL_PATH)));
                $title = Str::headline($pathPart !== '' && $pathPart !== '.' ? $pathPart : 'imported-skill');
            }
        }

        if ($slug === '') {
            $slug = Str::slug($title) ?: 'imported-skill-'.substr(md5($url), 0, 6);
        }

        return [
            'skill_slug' => $slug,
            'title' => mb_substr($title, 0, 150),
            'instructions' => mb_substr($text, 0, 9800),
            'raw_url' => $url,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeAgent(AgentProfile $agent): array
    {
        return [
            'id' => $agent->agent_profile_id,
            'slug' => $agent->slug,
            'name' => $agent->name,
            'role_title' => $agent->role_title,
            'project_name' => $agent->project_name,
            'app_code' => $agent->app_code ?? 'logbook',
            'agent_role' => $agent->agent_role ?? 'assistant',
            'scope_type' => $agent->scope_type ?? 'app',
            'scope_ref' => $agent->scope_ref,
            'schedule_mode' => $agent->schedule_mode ?? '24_7',
            'max_turns' => (int) ($agent->max_turns ?? 35),
            'run_budget_seconds' => (int) ($agent->run_budget_seconds ?? 480),
            'model_default' => $agent->model_default ?: 'hermes-agent',
            'system_prompt' => $agent->system_prompt,
            'self_learning_enabled' => (bool) ($agent->self_learning_enabled ?? true),
            'is_active' => (bool) $agent->is_active,
            'skills' => $agent->skills->map(static fn (AgentSkill $s): array => [
                'id' => $s->id,
                'skill_slug' => $s->skill_slug,
                'title' => $s->title,
                'instructions' => $s->instructions,
                'source_type' => $s->source_type,
                'is_active' => (bool) $s->is_active,
            ])->values()->all(),
            'mcp_endpoints' => $agent->mcpEndpoints->map(fn (AgentMcpEndpoint $ep): array => $this->serializeEndpoint($ep))->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeEndpoint(AgentMcpEndpoint $ep): array
    {
        return [
            'id' => $ep->id,
            'name' => $ep->name,
            'endpoint_url' => $ep->endpoint_url,
            'auth_header_name' => $ep->auth_header_name,
            'has_token' => $ep->hasToken(),
            'scope_tag' => $ep->scope_tag,
            'is_active' => (bool) $ep->is_active,
        ];
    }

    private function isAuthorized(Request $request): bool
    {
        if ($request->user() !== null) {
            return true;
        }

        $bearer = trim((string) $request->bearerToken());
        if ($bearer === '') {
            return false;
        }

        $envVars = $this->hermes->getEnvironmentVariables();
        $validTokens = array_filter([
            trim((string) env('HERMES_API_TOKEN', '')),
            trim((string) env('API_SERVER_KEY', '')),
            trim((string) ($envVars['API_SERVER_KEY'] ?? '')),
        ], static fn (string $v): bool => $v !== '');

        if ($validTokens === []) {
            return true;
        }

        foreach ($validTokens as $expected) {
            if (hash_equals($expected, $bearer)) {
                return true;
            }
        }

        return false;
    }
}
