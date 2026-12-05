<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    protected $primaryKey = 'appointment_id';

    protected $fillable = [
        'customer_id',
        'stylist_id',
        'service_id',
        'created_by',
        'appointment_date',
        'start_time',
        'end_time',
        'status',
        'cancellation_reason',
    ];

    protected $casts = [
        'appointment_date' => 'date:Y-m-d',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }

    public function stylist()
    {
        return $this->belongsTo(Stylist::class, 'stylist_id', 'stylist_id');
    }

    public function service()
    {
        return $this->belongsTo(Service::class, 'service_id', 'service_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function history()
    {
        return $this->hasMany(AppointmentStatusHistory::class, 'appointment_id', 'appointment_id')->orderBy('changed_at');
    }

    public function payment()
    {
        return $this->hasOne(Payment::class, 'appointment_id', 'appointment_id');
    }
}
