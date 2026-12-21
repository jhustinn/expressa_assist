<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentSkill extends Model
{
    protected $table = 'global.agent_skills';

    protected $fillable = [
        'agent_profile_id',
        'skill_slug',
        'title',
        'instructions',
        'source_type',
        'is_active',
    ];

    protected $casts = [
        'agent_profile_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(AgentProfile::class, 'agent_profile_id', 'agent_profile_id');
    }
}
