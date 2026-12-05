<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkingHour extends Model
{
    protected $primaryKey = 'working_hours_id';
    public $timestamps = false;

    protected $fillable = [
        'stylist_id',
        'day_of_week',
        'start_time',
        'end_time',
        'is_day_off',
    ];

    protected $casts = [
        'day_of_week' => 'integer',
        'is_day_off' => 'boolean',
    ];

    public function stylist()
    {
        return $this->belongsTo(Stylist::class, 'stylist_id', 'stylist_id');
    }
}
