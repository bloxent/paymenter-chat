<?php

namespace Paymenter\Extensions\Others\BloxentChat\Models;

use App\Models\Model;

class Hello extends Model
{
    protected $table = 'ext_bloxent_chat_hellos';

    protected $guarded = [];

    protected $casts = ['only_here' => 'boolean', 'is_on' => 'boolean'];
}
