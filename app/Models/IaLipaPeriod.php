<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** An archived (read-only) LIPA period of one IA: crop year + season. Table: ia_lipa_periods. */
class IaLipaPeriod extends Model
{
    public $timestamps = false;

    protected $table = 'ia_lipa_periods';

    protected $fillable = ['ia_profile_id', 'crop_year', 'season', 'closed_by'];

    protected function casts(): array
    {
        return ['crop_year' => 'integer', 'closed_at' => 'datetime'];
    }

    public static function isClosed(int $profileId, int $year, string $season): bool
    {
        return static::query()
            ->where('ia_profile_id', $profileId)->where('crop_year', $year)->where('season', $season)
            ->exists();
    }

    /** Keys like "2025wet" of every archived period of the profile. */
    public static function closedKeys(int $profileId): array
    {
        return static::query()->where('ia_profile_id', $profileId)->get()
            ->map(fn (self $p) => $p->crop_year.$p->season)->all();
    }

    /** One line per crop year + season: records, and whether it is archived. Newest first. */
    public static function summary(IaProfile $profile): Collection
    {
        $closed = static::query()->where('ia_profile_id', $profile->id)->get()
            ->keyBy(fn (self $p) => $p->crop_year.$p->season);

        return $profile->lipaEntries()
            ->selectRaw('crop_year, season, COUNT(*) AS records')
            ->groupBy('crop_year', 'season')
            ->orderByDesc('crop_year')->orderBy('season')
            ->get()
            ->map(fn ($row) => (object) [
                'year' => (int) $row->crop_year,
                'season' => $row->season,
                'label' => $row->crop_year.' · '.(IaLipaEntry::SEASONS[$row->season] ?? $row->season),
                'records' => (int) $row->records,
                'closed' => $closed->has($row->crop_year.$row->season),
                'closed_at' => $closed->get($row->crop_year.$row->season)?->closed_at,
            ]);
    }
}
