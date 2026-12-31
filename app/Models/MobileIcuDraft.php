<?php

namespace App\Models;

class MobileIcuDraft extends BaseModel
{
    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array'];
    }
}
