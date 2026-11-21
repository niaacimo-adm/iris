<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The "Communal Irrigation System's Profile" form of one IA profile. Table: ia_cis_profiles. */
class IaCisProfile extends Model
{
    protected $table = 'ia_cis_profiles';

    protected $guarded = ['id', 'ia_profile_id', 'updated_by'];

    protected function casts(): array
    {
        return [
            'permit_date' => 'date',
            'coll_as_of' => 'date',
            'works' => 'array', 'canals' => 'array', 'moa' => 'array', 'turnover' => 'array',
            'trainings' => 'array', 'loans' => 'array', 'cropping' => 'array', 'signatories' => 'array',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(IaProfile::class, 'ia_profile_id')->withTrashed();
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
