<?php

namespace Paymenter\Extensions\Others\BloxentChat\Models;

use App\Models\Model;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One talk with one person. */
class Talk extends Model
{
    public const array STATES = ['asks' => 'Reads our pages', 'waits' => 'Waits for you', 'open' => 'Talks', 'left' => 'Left a message', 'closed' => 'Over'];

    protected $table = 'ext_bloxent_chat_talks';

    protected $guarded = [];

    protected $casts = ['told' => 'boolean', 'is_blocked' => 'boolean', 'helped' => 'boolean', 'here_at' => 'datetime', 'waits_at' => 'datetime', 'first_at' => 'datetime', 'closed_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(Line::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function called(): string
    {
        return ($this->user?->name ?: $this->name) ?: 'Guest';
    }

    /** They have the shop open right now. */
    public function isHere(): bool
    {
        return (bool) $this->here_at?->gt(now()->subSeconds(60));
    }
}
