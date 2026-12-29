<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgentProfile;
use App\Models\AgentRun;
use App\Services\HermesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Process\Process;
use Throwable;

class AgentRunController extends Controller
{
    public function __construct(
        private readonly HermesService $hermes,
    ) {}

    /**
     * GET /v1/health
     */
    public function health(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'status' => 'ok',
            'service' => 'expressa-assist',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * POST /v1/runs
     * Compatible with Logbook HermesAgentService::startRun().
     */
    public function store(Request $request): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json([
                'ok' => false,
                'message' => 'Unauthorized: Bearer token tidak valid.',
            ], 401);
        }

        $input = trim((string) ($request->input('input') ?? $request->input('prompt') ?? ''));
        if ($input === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Field input/prompt wajib diisi.',
            ], 422);
        }

        $idempotencyKey = trim((string) $request->header('Idempotency-Key', ''));
        if ($idempotencyKey !== '') {
            $existing = AgentRun::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing instanceof AgentRun) {
                return response()->json([
                    'ok' => true,
                    'run_id' => $existing->run_id,
                    'session_id' => $existing->session_id,
                    'status' => $existing->status,
                ], 202);
            }
        }

        $metadata = $request->input('metadata');
        $metadataText = is_array($metadata) && $metadata !== []
            ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;

        $sessionId = trim((string) ($request->input('session_id') ?? ''));
        if ($sessionId === '') {
            $sessionId = 'sess_'.Str::lower(Str::random(16));
        }

        $runId = 'run_'.Str::lower(Str::random(20));
        $projectSlug = trim((string) ($request->input('project_slug') ?? data_get($metadata, 'project_slug', '')));
        $profile = trim((string) ($request->input('profile') ?? 'default')) ?: 'default';
        $callbackUrl = trim((string) ($request->input('callback_url') ?? ''));

        $run = AgentRun::query()->create([
            'run_id' => $runId,
            'session_id' => $sessionId,
            'project_slug' => $projectSlug !== '' ? $projectSlug : null,
            'profile' => $profile,
            'model' => is_string($request->input('model')) ? trim($request->input('model')) : null,
            'provider' => is_string($request->input('provider')) ? trim($request->input('provider')) : null,
            'status' => 'queued',
            'input_text' => $input,
            'metadata_text' => $metadataText,
            'callback_url' => $callbackUrl !== '' ? $callbackUrl : null,
            'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
            'started_at' => now(),
        ]);

        // Keep ephemeral git token in short-lived encrypted cache only (never in DB or logs)
        $incomingGitToken = trim((string) $request->input('git_token', ''));
        if ($incomingGitToken !== '') {
            Cache::put(
                'agent_run_git_token:'.$runId,
                Crypt::encryptString($incomingGitToken),
                now()->addMinutes(20),
            );
        }

        // Spawn detached background PHP CLI process immediately (zero PHP-FPM blocking & zero Cloudflare 524!)
        $this->spawnDetachedRunner($runId);

        return response()->json([
            'ok' => true,
            'run_id' => $run->run_id,
            'session_id' => $run->session_id,
            'status' => 'running',
        ], 202);
    }

    /**
     * Execute a queued AgentRun from detached CLI (`php artisan agent:execute-run {runId}`).
     */
    public function executeRunById(string $runId): void
    {
        $run = AgentRun::query()->where('run_id', trim($runId))->first();
        if (! $run instanceof AgentRun || $run->isTerminal()) {
            return;
        }

        $claimed = AgentRun::query()
            ->where('id', $run->id)
            ->where('status', 'queued')
            ->update([
                'status' => 'running',
                'started_at' => $run->started_at ?? now(),
                'updated_at' => now(),
            ]);

        if ($claimed === 0) {
            return;
        }

        $run->refresh();

        try {
            $result = $this->executeRun($run, null);

            if (! $result['ok']) {
                $run->forceFill([
                    'status' => 'failed',
                    'error_message' => $result['error'] ?? 'Agent run gagal.',
                    'finished_at' => now(),
                ])->save();
            } else {
                $run->forceFill([
                    'status' => 'completed',
                    'response_text' => (string) $result['response'],
                    'model' => $result['model'] ?? $run->model,
                    'provider' => $result['provider'] ?? $run->provider,
                    'turns_used' => max(1, (int) ($result['turns_used'] ?? 1)),
                    'error_message' => null,
                    'finished_at' => now(),
                ])->save();
            }
        } catch (Throwable $e) {
            Log::error('[AgentRunController] Background run exception', [
                'run_id' => $run->run_id,
                'error' => $e->getMessage(),
            ]);

            $run->forceFill([
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 500),
                'finished_at' => now(),
            ])->save();
        }

        $this->dispatchWebhookIfConfigured($run);
    }

    private function resolvePhpCliBinary(): string
    {
        $candidates = [
            '/usr/bin/php8.4',
            '/usr/bin/php',
            '/usr/local/bin/php',
            rtrim(PHP_BINDIR, '/').'/php',
        ];

        foreach ($candidates as $path) {
            if (is_string($path) && $path !== '' && is_executable($path) && ! str_contains(basename($path), 'fpm')) {
                return $path;
            }
        }

        if (is_string(PHP_BINARY) && PHP_BINARY !== '' && ! str_contains(basename(PHP_BINARY), 'fpm')) {
            return PHP_BINARY;
        }

        return 'php';
    }

    private function spawnDetachedRunner(string $runId): void
    {
        $safeRunId = preg_replace('/[^a-zA-Z0-9_-]/', '', $runId);
        if (! $safeRunId) {
            return;
        }

        $phpBin = $this->resolvePhpCliBinary();
        $artisan = base_path('artisan');
        $logFile = storage_path('logs/agent-runner.log');
        $cmd = sprintf(
            'nohup %s %s agent:execute-run %s >> %s 2>&1 </dev/null &',
            escapeshellarg($phpBin),
            escapeshellarg($artisan),
            escapeshellarg($safeRunId),
            escapeshellarg($logFile),
        );

        try {
            @exec($cmd);
        } catch (Throwable $e) {
            Log::warning('[AgentRunController] Failed to spawn detached runner', [
                'run_id' => $safeRunId,
                'php_bin' => $phpBin,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * GET /v1/runs/{runId} & GET /api/v1/agent/runs/{runId}
     */
    public function show(Request $request, string $runId): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $run = AgentRun::query()->where('run_id', trim($runId))->first();
        if (! $run instanceof AgentRun) {
            return response()->json(['ok' => false, 'message' => 'Run tidak ditemukan'], 404);
        }

        // Safety net: if a run stayed 'queued' for >4s, kick off detached CLI runner once.
        if ($run->status === 'queued' && $run->created_at && $run->created_at->diffInSeconds(now()) >= 4) {
            if (Cache::add('agent_run_rekick:'.$run->run_id, 1, now()->addSeconds(30))) {
                $this->spawnDetachedRunner($run->run_id);
            }
        }

        return response()->json([
            'ok' => true,
            'run_id' => $run->run_id,
            'session_id' => $run->session_id,
            'project' => $run->project_slug,
            'status' => $run->status,
            'turns_used' => $run->turns_used,
            'response' => $run->response_text,
            'error' => $run->error_message,
            'metadata' => $run->parsedMetadata(),
            'started_at' => $run->started_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
        ]);
    }

    /**
     * GET /v1/runs/{runId}/events — SSE stream that executes queued runs on-demand
     * and streams status/delta/done events compatible with Logbook TasklistQcController.
     */
    public function events(Request $request, string $runId): StreamedResponse|JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $run = AgentRun::query()->where('run_id', trim($runId))->first();
        if (! $run instanceof AgentRun) {
            return response()->json(['ok' => false, 'message' => 'Run tidak ditemukan'], 404);
        }

        // Safety net: if a run stayed 'queued' for >4s, kick off detached CLI runner once.
        if ($run->status === 'queued' && $run->created_at && $run->created_at->diffInSeconds(now()) >= 4) {
            if (Cache::add('agent_run_rekick:'.$run->run_id, 1, now()->addSeconds(30))) {
                $this->spawnDetachedRunner($run->run_id);
            }
        }

        $incomingBearer = $request->bearerToken();

        return response()->stream(function () use ($run, $incomingBearer): void {
            if (function_exists('set_time_limit')) {
                @set_time_limit(600);
            }

            $emitTerminal = function (AgentRun $doneRun): void {
                $this->emitSse('status', [
                    'run_id' => $doneRun->run_id,
                    'status' => $doneRun->status,
                    'cached' => true,
                ]);
                if (is_string($doneRun->response_text) && $doneRun->response_text !== '') {
                    $this->emitSse('delta', ['delta' => $doneRun->response_text]);
                }
                if ($doneRun->status === 'failed') {
                    $this->emitSse('error', [
                        'run_id' => $doneRun->run_id,
                        'status' => 'failed',
                        'message' => $doneRun->error_message ?: 'Agent run gagal.',
                    ]);
                } else {
                    $this->emitSse('done', [
                        'run_id' => $doneRun->run_id,
                        'status' => $doneRun->status,
                        'response' => $doneRun->response_text,
                        'turns_used' => $doneRun->turns_used,
                    ]);
                }
            };

            if ($run->isTerminal()) {
                $emitTerminal($run);

                return;
            }

            // Atomic DB claim: hanya 1 subscriber (Horizon atau browser) yang mengeksekusi run,
            // subscriber lain cukup menunggu hasil selesai agar /tmp/agent-workspaces/{runId} tidak saling timpa!
            $claimed = AgentRun::query()
                ->where('id', $run->id)
                ->where('status', 'queued')
                ->update([
                    'status' => 'running',
                    'started_at' => $run->started_at ?? now(),
                    'updated_at' => now(),
                ]);

            if ($claimed === 0) {
                $this->emitSse('status', [
                    'run_id' => $run->run_id,
                    'status' => 'running',
                    'message' => 'Menunggu eksekusi agent yang sedang berjalan...',
                ]);

                $deadline = time() + 540;
                while (time() < $deadline) {
                    usleep(1500000);
                    $run->refresh();
                    if ($run->isTerminal()) {
                        $emitTerminal($run);

                        return;
                    }
                    echo ": keepalive\n\n";
                    if (ob_get_level() > 0) {
                        @ob_flush();
                    }
                    flush();
                }

                $this->emitSse('error', [
                    'run_id' => $run->run_id,
                    'status' => 'failed',
                    'message' => 'Timeout menunggu eksekusi agent.',
                ]);

                return;
            }

            $run->refresh();

            $this->emitSse('status', [
                'run_id' => $run->run_id,
                'status' => 'running',
                'message' => 'Expressa Assist sedang memproses agent...',
            ]);

            try {
                $result = $this->executeRun($run, $incomingBearer);

                if (! $result['ok']) {
                    $run->forceFill([
                        'status' => 'failed',
                        'error_message' => $result['error'],
                        'finished_at' => now(),
                    ])->save();

                    $this->emitSse('error', [
                        'run_id' => $run->run_id,
                        'status' => 'failed',
                        'message' => $result['error'],
                    ]);

                    $this->dispatchWebhookIfConfigured($run);

                    return;
                }

                $responseText = (string) $result['response'];
                $run->forceFill([
                    'status' => 'completed',
                    'response_text' => $responseText,
                    'model' => $result['model'] ?? $run->model,
                    'provider' => $result['provider'] ?? $run->provider,
                    'turns_used' => max(1, (int) ($result['turns_used'] ?? 1)),
                    'error_message' => null,
                    'finished_at' => now(),
                ])->save();

                // Stream response in readable chunks
                foreach (str_split($responseText, 400) as $chunk) {
                    $this->emitSse('delta', ['delta' => $chunk]);
                }

                $this->emitSse('done', [
                    'run_id' => $run->run_id,
                    'status' => 'completed',
                    'response' => $responseText,
                    'turns_used' => $run->turns_used,
                    'model' => $run->model,
                    'provider' => $run->provider,
                ]);

                $this->dispatchWebhookIfConfigured($run);
            } catch (Throwable $e) {
                Log::error('[AgentRunController] Run execution exception', [
                    'run_id' => $run->run_id,
                    'error' => $e->getMessage(),
                ]);

                $run->forceFill([
                    'status' => 'failed',
                    'error_message' => mb_substr($e->getMessage(), 0, 500),
                    'finished_at' => now(),
                ])->save();

                $this->emitSse('error', [
                    'run_id' => $run->run_id,
                    'status' => 'failed',
                    'message' => $run->error_message,
                ]);

                $this->dispatchWebhookIfConfigured($run);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-transform',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * GET /api/v1/agent/runs/{runId}/approvals — list pending hard-gate approvals for a run.
     */
    public function approvals(Request $request, string $runId): JsonResponse
    {
        if (! $this->isAuthorized($request)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        return response()->json([
            'ok' => true,
            'run_id' => $runId,
            'approvals' => [],
        ]);
    }

    /**
     * Execute the run exclusively via Hermes Gateway (/v1/chat/completions, model: hermes-agent),
     * matching the exact same endpoint and model used by the AI Assist Drawer.
     *
     * @return array{ok: bool, response: string, model?: string|null, provider?: string|null, turns_used?: int, error?: string}
     */
    private function executeRun(AgentRun $run, ?string $incomingBearer): array
    {
        $envVars = $this->hermes->getEnvironmentVariables();
        $apiKey = trim((string) (
            $incomingBearer
            ?: config('services.hermes.api_token', '')
            ?: ($envVars['API_SERVER_KEY'] ?? '')
        ));

        $candidates = [];
        $configuredGateway = rtrim((string) config('services.hermes.gateway_url', ''), '/');
        if ($configuredGateway !== '') {
            $candidates[] = $configuredGateway;
        }
        $appUrl = rtrim((string) config('app.url', ''), '/');
        if ($appUrl !== '' && ! in_array($appUrl, $candidates, true)) {
            $candidates[] = $appUrl;
        }
        foreach (['http://127.0.0.1:9119', 'http://127.0.0.1:9120', 'http://127.0.0.1:8643', 'http://127.0.0.1:8642'] as $loopback) {
            if (! in_array($loopback, $candidates, true)) {
                $candidates[] = $loopback;
            }
        }

        $meta = [];
        if (is_string($run->metadata_text) && trim($run->metadata_text) !== '') {
            $decodedMeta = json_decode($run->metadata_text, true);
            if (is_array($decodedMeta)) {
                $meta = $decodedMeta;
            }
        }

        // Resolve AgentProfile by slug (from profile or metadata.agent_slug) to inject persona, skills & MCP endpoints
        $agentSlug = trim((string) (
            data_get($meta, 'agent_slug')
            ?: ($run->profile && $run->profile !== 'default' ? $run->profile : '')
        ));
        $agentProfile = $agentSlug !== ''
            ? AgentProfile::query()->with(['skills', 'mcpEndpoints'])->where('slug', $agentSlug)->where('is_active', true)->first()
            : null;

        $messages = [];
        if ($agentProfile instanceof AgentProfile) {
            $sysPrompt = $agentProfile->buildRuntimeSystemPrompt();
            if ($sysPrompt !== '') {
                $messages[] = ['role' => 'system', 'content' => $sysPrompt];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $run->input_text];

        $modelToUse = $run->model ?: ($agentProfile?->model_default ?: 'hermes-agent');

        // 1. Resolve workspace: either configured static path OR on-demand ephemeral shallow clone from repository_full_name
        $projectSlug = trim((string) ($run->project_slug ?? ''));
        $projectCfg = $projectSlug !== '' ? config("agent_api.projects.{$projectSlug}") : null;
        $staticWorkspace = is_array($projectCfg) ? trim((string) ($projectCfg['path'] ?? '')) : '';
        $repoFullName = trim((string) data_get($meta, 'repository_full_name', ''));
        $gitBranch = trim((string) data_get($meta, 'git_branch', ''));
        $baseBranch = trim((string) data_get($meta, 'git_base_branch', 'staging')) ?: 'staging';

        $hermesBin = trim((string) config('agent_api.hermes_bin', '/home/expressa/.local/bin/hermes'));
        $hermesHome = trim((string) config('agent_api.home', '/home/expressa/.hermes-dev'));
        $cliProfile = trim((string) config('agent_api.default_profile', 'agent-api-dev'));

        $workspacePath = ($staticWorkspace !== '' && is_dir($staticWorkspace)) ? $staticWorkspace : '';
        $isEphemeral = false;
        $ephemeralDir = '';

        // On-Demand Ephemeral Shallow Clone (zero manual per-app clone needed!)
        if (
            $workspacePath === ''
            && $repoFullName !== ''
            && preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repoFullName) === 1
            && $hermesBin !== ''
            && is_executable($hermesBin)
        ) {
            $safeRunId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $run->run_id) ?: Str::random(12);
            $ephemeralDir = '/tmp/agent-workspaces/'.$safeRunId;
            if (! is_dir('/tmp/agent-workspaces')) {
                @mkdir('/tmp/agent-workspaces', 0775, true);
            }

            $ephemeralGitToken = '';
            $encryptedCacheToken = Cache::pull('agent_run_git_token:'.$run->run_id);
            if (is_string($encryptedCacheToken) && $encryptedCacheToken !== '') {
                try {
                    $ephemeralGitToken = trim(Crypt::decryptString($encryptedCacheToken));
                } catch (Throwable) {
                    $ephemeralGitToken = '';
                }
            }

            $ghToken = $ephemeralGitToken !== ''
                ? $ephemeralGitToken
                : trim((string) (config('services.github.token', '') ?: env('GITHUB_TOKEN', '') ?: ($envVars['GITHUB_TOKEN'] ?? '')));
            $cloneEnv = [
                'GIT_TERMINAL_PROMPT' => '0',
                'HOME' => dirname($hermesHome) ?: '/home/expressa',
                'GIT_SSH_COMMAND' => 'ssh -o BatchMode=yes -o StrictHostKeyChecking=accept-new',
            ];

            $cloneUrls = [];
            if ($ghToken !== '') {
                $cloneUrls[] = "https://x-access-token:{$ghToken}@github.com/{$repoFullName}.git";
            }
            $cloneUrls[] = "git@github.com:{$repoFullName}.git";

            $lastCloneErr = '';
            $branchCandidates = array_values(array_unique(array_filter([$baseBranch, 'staging', 'main', ''])));
            foreach ($cloneUrls as $tryUrl) {
                foreach ($branchCandidates as $tryBranch) {
                    $this->cleanupDir($ephemeralDir);
                    $cloneArgs = ['git', 'clone', '--depth=1'];
                    if ($tryBranch !== '') {
                        $cloneArgs[] = '--branch';
                        $cloneArgs[] = $tryBranch;
                    }
                    $cloneArgs[] = $tryUrl;
                    $cloneArgs[] = $ephemeralDir;

                    $cloneProc = new Process(
                        $cloneArgs,
                        '/tmp',
                        $cloneEnv,
                        null,
                        60,
                    );
                    $cloneProc->run();

                    if ($cloneProc->isSuccessful() && is_dir($ephemeralDir.'/.git')) {
                        $workspacePath = $ephemeralDir;
                        $isEphemeral = true;
                        if ($tryBranch !== '') {
                            $baseBranch = $tryBranch;
                        }
                        break 2;
                    }
                    $lastCloneErr = mb_substr($cloneProc->getErrorOutput(), 0, 300);
                    // Only retry other branch names when the error is specifically a missing remote branch
                    if (! str_contains($lastCloneErr, 'Remote branch') && ! str_contains($lastCloneErr, 'not found in upstream')) {
                        break;
                    }
                }
            }

            if (! $isEphemeral) {
                Log::warning('[AgentRunController] Ephemeral git clone failed', [
                    'run_id' => $run->run_id,
                    'repo' => $repoFullName,
                    'stderr' => $lastCloneErr,
                ]);
                $this->cleanupDir($ephemeralDir);

                return [
                    'ok' => false,
                    'response' => '',
                    'error' => "Ephemeral git clone gagal untuk {$repoFullName}: {$lastCloneErr}",
                ];
            }
        }

        if ($workspacePath !== '' && is_dir($workspacePath) && $hermesBin !== '' && is_executable($hermesBin)) {
            try {
                // Isolate work on task branch before invoking Hermes CLI (resume existing remote branch if present!)
                if ($gitBranch !== '' && preg_match('/^[a-zA-Z0-9._\/-]+$/', $gitBranch) === 1 && is_dir($workspacePath.'/.git')) {
                    $gitPrep = Process::fromShellCommandline(
                        $isEphemeral
                            ? sprintf(
                                'git fetch origin %s --depth=1 2>/dev/null && git checkout -B %s FETCH_HEAD || git checkout -B %s',
                                escapeshellarg($gitBranch),
                                escapeshellarg($gitBranch),
                                escapeshellarg($gitBranch),
                            )
                            : sprintf(
                                'git fetch origin %s --quiet || true; git checkout -B %s origin/%s 2>/dev/null || git checkout -B %s',
                                escapeshellarg($baseBranch),
                                escapeshellarg($gitBranch),
                                escapeshellarg($baseBranch),
                                escapeshellarg($gitBranch),
                            ),
                        $workspacePath,
                        ['GIT_TERMINAL_PROMPT' => '0'],
                        null,
                        30,
                    );
                    $gitPrep->run();

                    // For AI QC runs on ANY app repo (e.g. operasional-fjm, procon-fjm, marketing-agentic, logbook),
                    // refresh runner scripts from base branch if present, or fall back to shared /home/expressa/.qc-tools/scripts.
                    $isQcRun = str_contains($agentSlug, 'qc')
                        || str_contains((string) $run->input_text, 'qc-l3-e2e.mjs')
                        || str_contains((string) $run->input_text, 'qc-l2-smoke.mjs');
                    if ($isEphemeral && $isQcRun) {
                        $refreshQcScripts = Process::fromShellCommandline(
                            sprintf(
                                'git checkout origin/%s -- scripts/qc-l2-smoke.mjs scripts/qc-l3-e2e.mjs 2>/dev/null || true',
                                escapeshellarg($baseBranch),
                            ),
                            $workspacePath,
                            ['GIT_TERMINAL_PROMPT' => '0'],
                            null,
                            15,
                        );
                        $refreshQcScripts->run();

                        $sharedScriptsDir = '/home/expressa/.qc-tools/scripts';
                        foreach (['qc-l2-smoke.mjs', 'qc-l3-e2e.mjs'] as $scriptName) {
                            $targetPath = $workspacePath.'/scripts/'.$scriptName;
                            $sharedPath = $sharedScriptsDir.'/'.$scriptName;
                            if (! is_file($targetPath) && is_file($sharedPath)) {
                                if (! is_dir($workspacePath.'/scripts')) {
                                    @mkdir($workspacePath.'/scripts', 0775, true);
                                }
                                @copy($sharedPath, $targetPath);
                            }
                        }
                    }
                }

                $fullPrompt = $run->input_text;
                if ($agentProfile instanceof AgentProfile) {
                    $sysPrompt = $agentProfile->buildRuntimeSystemPrompt();
                    if ($sysPrompt !== '') {
                        $fullPrompt = $sysPrompt."\n\n---\n\n".$fullPrompt;
                    }
                }

                // Read execution limits from DB AgentProfile first (configurable via Agent Registry UI, not .env!)
                $dbMaxTurns = $agentProfile?->max_turns ? (int) $agentProfile->max_turns : null;
                $dbBudget = $agentProfile?->run_budget_seconds ? (int) $agentProfile->run_budget_seconds : null;
                $maxTurns = max(35, min(80, $dbMaxTurns ?? (int) config('agent_api.max_turns', 50)));
                $budget = max(300, min(1800, $dbBudget ?? (int) config('agent_api.run_budget', 600)));
                @set_time_limit($budget + 90);

                $cmd = [
                    $hermesBin,
                    '-p', $cliProfile,
                    'chat',
                    '--in', $workspacePath,
                    '--max-turns', (string) $maxTurns,
                    '--run-budget', (string) $budget,
                    '-q', $fullPrompt,
                    '-Q',
                ];

                $stdout = '';
                $stderr = '';
                $proc = null;

                // Expose shared Playwright runtime (/home/expressa/.qc-tools/node_modules) to ephemeral workspaces
                $sharedQcNodeModules = '/home/expressa/.qc-tools/node_modules';
                $workspaceNodeModules = $workspacePath.'/node_modules';
                $createdNodeModulesLink = false;
                if ($isEphemeral && is_dir($sharedQcNodeModules) && ! file_exists($workspaceNodeModules) && ! is_link($workspaceNodeModules)) {
                    $createdNodeModulesLink = @symlink($sharedQcNodeModules, $workspaceNodeModules);
                }

                // Auto-detect NVM node bin so `node` & `npx` are always available in Hermes CLI PATH
                $nvmBins = glob('/home/expressa/.nvm/versions/node/*/bin') ?: [];
                rsort($nvmBins);
                $nodeBinPrefix = $nvmBins !== [] ? ($nvmBins[0].':') : '';
                $cliPath = $nodeBinPrefix.'/home/expressa/.local/bin:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin';

                // Extract signed QC upload URLs & IDs so Playwright runner scripts always receive them via env
                // even if the LLM omits long command-line flags when invoking node scripts/qc-l*-*.mjs.
                $qcEnv = [];
                $inputStr = (string) ($run->input_text ?? '');
                if (preg_match('/--preview-upload-url\s+"([^"]+)"/', $inputStr, $mPreview)) {
                    $qcEnv['QC_PREVIEW_UPLOAD_URL'] = trim($mPreview[1]);
                }
                if (preg_match('/--screenshot-upload-url\s+"([^"]+)"/', $inputStr, $mShot)) {
                    $qcEnv['QC_SCREENSHOT_UPLOAD_URL'] = trim($mShot[1]);
                }
                if (! empty($meta['tasklist_id'])) {
                    $qcEnv['QC_TASK_ID'] = (string) $meta['tasklist_id'];
                }
                if (! empty($meta['qc_run_id'])) {
                    $qcEnv['QC_RUN_ID'] = (string) $meta['qc_run_id'];
                }

                // Retry once automatically if an upstream model (e.g. DeepSeek) leaks raw <｜DSML｜> or <function_calls> text
                for ($attempt = 1; $attempt <= 2; $attempt++) {
                    $proc = new Process($cmd, $workspacePath, array_merge([
                        'HERMES_HOME' => $hermesHome,
                        'HOME' => dirname($hermesHome) ?: '/home/expressa',
                        'GIT_TERMINAL_PROMPT' => '0',
                        'NODE_PATH' => is_dir($sharedQcNodeModules) ? $sharedQcNodeModules : '',
                        'PATH' => $cliPath,
                    ], $qcEnv), null, $budget + 30);

                    $proc->start();
                    while ($proc->isRunning()) {
                        usleep(5000000);
                        if (PHP_SAPI !== 'cli') {
                            echo ": keepalive\n\n";
                            if (ob_get_level() > 0) {
                                @ob_flush();
                            }
                            flush();
                        }
                    }
                    $stdout = trim($proc->getOutput());
                    $stderr = trim($proc->getErrorOutput());

                    $leakedToolMarkup = str_contains($stdout, '｜DSML｜') || str_contains($stdout, '<function_calls>');
                    if (! $leakedToolMarkup || $attempt === 2) {
                        break;
                    }

                    Log::info('[AgentRunController] Detected leaked raw tool markup from model, retrying once', [
                        'run_id' => $run->run_id,
                    ]);
                }

                $hasTraceback = str_contains($stderr, 'Traceback (most recent call last)');
                $cliUsable = ($proc->isSuccessful() || ! $hasTraceback) && $stdout !== '';

                if ($createdNodeModulesLink && is_link($workspaceNodeModules)) {
                    @unlink($workspaceNodeModules);
                }

                // Auto-commit any uncommitted edits & push task branch before ephemeral cleanup (zero work lost!)
                // Skip for QC agents so QC runs never modify or push to the programmer's feature branch.
                if ($isEphemeral && $gitBranch !== '' && $cliUsable && ! str_contains($agentSlug, 'qc')) {
                    $commitAndPushCmd = sprintf(
                        'if [ -n "$(git status --porcelain)" ]; then git config user.name "Hermes AI Agent"; git config user.email "ai-agent@richz.id"; git add -A && git commit -m %s || true; fi; git push -u origin %s 2>/dev/null || true',
                        escapeshellarg("feat(ai): progress on {$gitBranch}"),
                        escapeshellarg($gitBranch),
                    );
                    $pushProc = Process::fromShellCommandline(
                        $commitAndPushCmd,
                        $workspacePath,
                        ['GIT_TERMINAL_PROMPT' => '0'],
                        null,
                        60,
                    );
                    $pushProc->run();
                }

                if ($cliUsable) {
                    return [
                        'ok' => true,
                        'response' => $stdout,
                        'model' => $modelToUse,
                        'provider' => $isEphemeral ? 'hermes-cli-ephemeral' : 'hermes-cli',
                        'turns_used' => 1,
                    ];
                }

                Log::warning('[AgentRunController] Hermes CLI failed', [
                    'run_id' => $run->run_id,
                    'exit_code' => $proc->getExitCode(),
                    'stderr' => mb_substr($stderr, 0, 500),
                ]);

                return [
                    'ok' => false,
                    'response' => $stdout,
                    'error' => 'Hermes CLI gagal (exit '.$proc->getExitCode().'): '.mb_substr($stderr !== '' ? $stderr : $stdout, 0, 400),
                ];
            } catch (Throwable $e) {
                return [
                    'ok' => false,
                    'response' => '',
                    'error' => 'Hermes CLI exception: '.$e->getMessage(),
                ];
            } finally {
                if ($isEphemeral && $ephemeralDir !== '') {
                    $this->cleanupDir($ephemeralDir);
                }
            }
        }

        // 2. Fallback for non-workspace runs: OpenAI-compatible Hermes Gateway (/v1/chat/completions)
        $headers = ['Accept' => 'application/json'];
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer '.$apiKey;
        }

        $errors = [];

        foreach ($candidates as $baseUrl) {
            try {
                $gwRes = Http::withHeaders($headers)
                    ->withoutVerifying()
                    ->timeout(180)
                    ->post($baseUrl.'/v1/chat/completions', [
                        'model' => $modelToUse,
                        'messages' => $messages,
                    ]);

                if ($gwRes->successful()) {
                    $content = trim((string) $gwRes->json('choices.0.message.content', ''));
                    if ($content !== '') {
                        return [
                            'ok' => true,
                            'response' => $content,
                            'model' => (string) $gwRes->json('model', $modelToUse),
                            'provider' => 'hermes-gateway',
                            'turns_used' => 1,
                        ];
                    }
                    $errors[] = "{$baseUrl} -> empty content";
                } else {
                    $errors[] = "{$baseUrl} -> HTTP {$gwRes->status()}";
                }
            } catch (Throwable $e) {
                $errors[] = "{$baseUrl} -> ".mb_substr($e->getMessage(), 0, 100);
            }
        }

        $summaryError = 'Hermes Gateway gagal dihubungi: '.implode(' | ', $errors);

        Log::warning('[AgentRunController] All Hermes Gateway candidates failed', [
            'run_id' => $run->run_id,
            'candidates' => $candidates,
            'errors' => $errors,
        ]);

        return [
            'ok' => false,
            'response' => '',
            'error' => $summaryError,
        ];
    }

    private function cleanupDir(string $dir): void
    {
        if ($dir === '' || ! str_starts_with($dir, '/tmp/agent-workspaces/') || ! is_dir($dir)) {
            return;
        }
        $proc = new Process(['rm', '-rf', $dir], '/tmp', null, null, 20);
        $proc->run();
    }

    private function dispatchWebhookIfConfigured(AgentRun $run): void
    {
        $callbackUrl = trim((string) ($run->callback_url ?? ''));
        if ($callbackUrl === '') {
            return;
        }

        $payload = [
            'event' => $run->status === 'failed' ? 'run.failed' : 'run.completed',
            'run_id' => $run->run_id,
            'session_id' => $run->session_id,
            'project' => $run->project_slug,
            'status' => $run->status,
            'turns_used' => $run->turns_used,
            'response' => $run->response_text,
            'error' => $run->error_message,
            'metadata' => $run->parsedMetadata(),
            'finished_at' => $run->finished_at?->toIso8601String(),
        ];

        $rawBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json'];

        $secret = trim((string) env('AGENT_API_WEBHOOK_SECRET', ''));
        if ($secret !== '') {
            $headers['X-Hermes-Signature'] = 'sha256='.hash_hmac('sha256', $rawBody, $secret);
        }

        try {
            Http::withHeaders($headers)
                ->timeout(15)
                ->withBody($rawBody, 'application/json')
                ->post($callbackUrl);
        } catch (Throwable $e) {
            Log::warning('[AgentRunController] Webhook callback failed', [
                'run_id' => $run->run_id,
                'callback_url' => $callbackUrl,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function isAuthorized(Request $request): bool
    {
        $envVars = $this->hermes->getEnvironmentVariables();
        $expectedTokens = array_values(array_filter(array_map('trim', [
            (string) env('HERMES_API_TOKEN', ''),
            (string) env('API_SERVER_KEY', ''),
            (string) ($envVars['API_SERVER_KEY'] ?? ''),
        ])));

        // If no server token is configured yet, allow requests (dev/internal mode)
        if ($expectedTokens === []) {
            return true;
        }

        $provided = trim((string) ($request->bearerToken() ?: $request->header('X-API-Key', '')));
        if ($provided === '') {
            return false;
        }

        foreach ($expectedTokens as $token) {
            if (hash_equals($token, $provided)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function emitSse(string $event, array $data): void
    {
        echo "event: {$event}\n";
        echo 'data: '.(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}')."\n\n";
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        @flush();
    }
}
