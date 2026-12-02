<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarEventAttachment extends Model
{
    protected $table = 'calendar_event_attachments';

    protected $fillable = ['calendar_event_id', 'original_name', 'path', 'mime', 'size', 'uploaded_by'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class, 'calendar_event_id');
    }
}
