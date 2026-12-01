<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * One image sent inside a ticket comment (a screenshot or photo).
 */
class TicketCommentAttachment extends Model
{
    protected $fillable = ['ticket_comment_id', 'path', 'original_name', 'mime', 'size'];

    public function comment()
    {
        return $this->belongsTo(TicketComment::class, 'ticket_comment_id');
    }

    public function getUrlAttribute(): string
    {
        return Storage::url($this->path);
    }
}
