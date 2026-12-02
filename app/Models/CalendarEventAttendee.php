<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarEventAttendee extends Model
{
    public const STATUSES = [
        'registered' => 'Registered',
        'present' => 'Present',
        'absent' => 'Absent',
    ];

    public const SEXES = ['M' => 'Male', 'F' => 'Female'];

    protected $table = 'calendar_event_attendees';

    protected $fillable = [
        'calendar_event_id', 'ia_profile_id', 'ia_officer_id', 'name', 'position', 'sex',
        'contact_number', 'organization', 'status', 'remarks', 'created_by',
        'is_senior', 'is_pwd', 'is_ip', 'ip_tribe',
    ];

    protected $casts = ['is_senior' => 'boolean', 'is_pwd' => 'boolean', 'is_ip' => 'boolean'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class, 'calendar_event_id');
    }

    public function iaProfile(): BelongsTo
    {
        return $this->belongsTo(IaProfile::class, 'ia_profile_id')->withTrashed();
    }
}
