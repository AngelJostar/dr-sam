<?php

namespace App\Models;

class CbtaNptInvitation extends BaseModel
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'decided_at' => 'datetime', 'enable_npt' => 'boolean'];
    }
}
