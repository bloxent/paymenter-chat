<?php

namespace Paymenter\Extensions\Others\BloxentChat\Models;

use App\Models\Model;

class Here extends Model
{
    protected $table = 'ext_bloxent_chat_people';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['is_on' => 'boolean', 'seen_at' => 'datetime'];
}
