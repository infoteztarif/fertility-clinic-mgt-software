<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VaccinationSchedule extends Model
{
    use HasFactory;

    protected $guarded = [];

    /**
     * The status to show: a vaccine that was not given by its due date is overdue.
     */
    public function getDisplayStatusAttribute(): string
    {
        if ($this->status === 'Administered') {
            return 'Administered';
        }

        return $this->due_date < now()->toDateString() ? 'Overdue' : 'Scheduled';
    }

    public function baby()
    {
        return $this->belongsTo(BabyRecord::class, 'baby_record_id');
    }
}
