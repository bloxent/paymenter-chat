<?php

namespace Paymenter\Extensions\Others\BloxentChat\Models;

use App\Models\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;

class Line extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'ext_bloxent_chat_lines';

    protected $guarded = [];

    protected $casts = ['more' => 'array'];

    public function talk(): BelongsTo
    {
        return $this->belongsTo(Talk::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** What happened, in the language of whoever reads it. */
    public function said(): string
    {
        return __('bxchat::t.w_'.$this->text, ['name' => $this->more['name'] ?? '']);
    }

    /** Plain text: escaped first, then addresses become links and line breaks stay. */
    public function html(): HtmlString
    {
        $text = preg_replace_callback('~https?://[^\s<>"\']+?(?=(?:&(?:quot|lt|gt|#039);|[.,;:!?)\]])*(?:\s|$|&(?:quot|lt|gt|#039);))~u', fn (array $m): string => '<a href="'.$m[0].'" target="_blank" rel="noopener noreferrer nofollow">'.$m[0].'</a>', e((string) $this->text));

        return new HtmlString(nl2br($text ?? e((string) $this->text), false));
    }
}
