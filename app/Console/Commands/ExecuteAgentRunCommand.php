<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\AgentRunController;
use Illuminate\Console\Command;

class ExecuteAgentRunCommand extends Command
{
    protected $signature = 'agent:execute-run {runId : The run_id to execute in background}';

    protected $description = 'Execute a queued AgentRun in a detached background process (zero Cloudflare 524 / PHP-FPM blocking).';

    public function handle(AgentRunController $controller): int
    {
        $runId = trim((string) $this->argument('runId'));
        if ($runId === '') {
            return self::FAILURE;
        }

        $controller->executeRunById($runId);

        return self::SUCCESS;
    }
}
