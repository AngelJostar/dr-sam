<?php

namespace App\Models;

class DoctorTeamMember extends BaseModel
{
    protected $hidden = ['invitation_hash'];

    protected function casts(): array
    {
        return ['clinic_ids' => 'array', 'permissions' => 'array', 'service_ids' => 'array',
            'invitation_expires_at' => 'datetime', 'expires_at' => 'datetime', 'accepted_at' => 'datetime'];
    }

    public function doctor() { return $this->belongsTo(Doctor::class); }
    public function user() { return $this->belongsTo(User::class); }
}
