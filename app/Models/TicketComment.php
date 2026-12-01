<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketComment extends Model
{
    protected $fillable = ['ticket_id', 'user_id', 'body'];

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Screenshots / photos sent with this comment. */
    public function attachments()
    {
        return $this->hasMany(TicketCommentAttachment::class, 'ticket_comment_id')->orderBy('id');
    }

    /** What the conversation needs to draw the pictures: [{url, name}, ...]. */
    public function imageList(): array
    {
        return $this->attachments
            ->map(fn (TicketCommentAttachment $file) => ['url' => $file->url, 'name' => $file->original_name])
            ->values()
            ->all();
    }

    /** A one-line description for places that cannot show the pictures (chat list, emails). */
    public function imageSummary(): ?string
    {
        $count = $this->attachments->count();

        return $count === 0 ? null : 'Sent '.$count.($count === 1 ? ' photo' : ' photos');
    }
}
