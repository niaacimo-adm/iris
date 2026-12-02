<?php

namespace App\Models;

use App\Models\Scopes\OfficeScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CalendarEvent extends Model
{
    use SoftDeletes;

    /** key => [label, colour used on the calendar] */
    public const TYPES = [
        'event' => ['Event', '#d97706'],
        'seminar' => ['Seminar', '#2563eb'],
        'training' => ['Training', '#16a34a'],
        'note' => ['Note / Reminder', '#7c3aed'],
    ];

    public const STATUSES = [
        'scheduled' => 'Scheduled',
        'ongoing' => 'Ongoing',
        'completed' => 'Completed',
        'postponed' => 'Postponed',
        'cancelled' => 'Cancelled',
    ];

    public const ENTITY = 'calendar_event';

    protected $table = 'calendar_events';

    protected $fillable = [
        'office_id', 'type', 'status', 'title', 'description', 'venue', 'resource_person',
        'starts_at', 'ends_at', 'all_day', 'expected_participants', 'actual_participants',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'all_day' => 'boolean',
        ];
    }

    /** One IMO never sees another IMO's events (region-wide roles see all). */
    protected static function booted(): void
    {
        static::addGlobalScope(new OfficeScope);
    }

    public static function typeLabel(string $type): string
    {
        return self::TYPES[$type][0] ?? ucfirst($type);
    }

    public static function typeColor(string $type): string
    {
        return self::TYPES[$type][1] ?? '#6b7280';
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function iaProfiles(): BelongsToMany
    {
        return $this->belongsToMany(IaProfile::class, 'calendar_event_ias', 'calendar_event_id', 'ia_profile_id');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(CalendarEventAttendee::class, 'calendar_event_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(CalendarEventAttachment::class, 'calendar_event_id');
    }
}
