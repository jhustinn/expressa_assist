<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class AgentMcpEndpoint extends Model
{
    protected $table = 'global.agent_mcp_endpoints';

    protected $fillable = [
        'agent_profile_id',
        'name',
        'endpoint_url',
        'auth_header_name',
        'auth_token_encrypted',
        'scope_tag',
        'is_active',
    ];

    protected $hidden = [
        'auth_token_encrypted',
    ];

    protected $casts = [
        'agent_profile_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(AgentProfile::class, 'agent_profile_id', 'agent_profile_id');
    }

    public function setPlainToken(?string $token): void
    {
        $clean = trim((string) $token);
        $this->auth_token_encrypted = $clean !== '' ? Crypt::encryptString($clean) : null;
    }

    public function getDecryptedToken(): ?string
    {
        if (! $this->auth_token_encrypted) {
            return null;
        }
        try {
            return Crypt::decryptString($this->auth_token_encrypted);
        } catch (Throwable) {
            return null;
        }
    }

    public function hasToken(): bool
    {
        return ! empty($this->auth_token_encrypted);
    }
}
