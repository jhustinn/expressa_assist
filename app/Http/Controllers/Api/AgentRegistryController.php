<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgentMcpEndpoint;
use App\Models\AgentProfile;
use App\Models\AgentSkill;
use App\Services\HermesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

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
