<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VaccinationSchedule extends Model
{
    use HasFactory;

    protected $guarded = [];

    /**
     * "Overdue" is derived from the due date, so it is right without a nightly job.
     */
    public function currentStatus(): string
    {
        return $this->status === 'Scheduled' && $this->due_date < now()->toDateString() ? 'Overdue' : $this->status;
    }

    public function baby()
    {
        return $this->belongsTo(BabyRecord::class, 'baby_record_id');
    }
}
