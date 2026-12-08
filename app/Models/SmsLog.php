<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsLog extends Model
{
    protected $fillable = [
        'user_id', 'student_id', 'event', 'to', 'title', 'message',
        'status', 'reason', 'attempts', 'send_after', 'sent_at',
    ];

    protected $casts = [
        'send_after' => 'datetime',
        'sent_at'    => 'datetime',
    ];

    public function scopeSent($q)
    {
        return $q->where('status', 'sent');
    }
}
