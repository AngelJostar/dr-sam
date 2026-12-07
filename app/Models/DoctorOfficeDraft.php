<?php

namespace App\Models;

class DoctorOfficeDraft extends BaseModel
{
    protected function casts(): array
    {
        return ['content' => 'array', 'attachment' => 'array', 'approved_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function patient() { return $this->belongsTo(Patient::class); }
    public function author() { return $this->belongsTo(User::class, 'captured_by'); }
    public function service() { return $this->belongsTo(Service::class); }
    public function format() { return $this->belongsTo(ServiceFormat::class, 'service_format_id'); }
}
