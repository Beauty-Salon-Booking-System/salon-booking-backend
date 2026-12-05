<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Stylist extends Model
{
    protected $primaryKey = 'stylist_id';

    protected $fillable = [
        'user_id',
        'full_name',
        'phone',
        'email',
        'skills',
        'bio',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function services()
    {
        return $this->belongsToMany(Service::class, 'stylist_services', 'stylist_id', 'service_id');
    }

    public function workingHours()
    {
        return $this->hasMany(WorkingHour::class, 'stylist_id', 'stylist_id')->orderBy('day_of_week');
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class, 'stylist_id', 'stylist_id');
    }
}
