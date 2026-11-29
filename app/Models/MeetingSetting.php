<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One admin-edited booking rule, stored as JSON under its config key (see App\Support\MeetingSettings). */
class MeetingSetting extends Model
{
    protected $fillable = ['key', 'value'];
}
