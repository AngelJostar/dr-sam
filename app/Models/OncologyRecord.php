<?php

namespace App\Models;

class OncologyRecord extends BaseModel
{
    protected function casts(): array
    {
        return ['value' => 'array', 'version' => 'integer'];
    }
}
