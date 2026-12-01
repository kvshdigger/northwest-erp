<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyEmailSetting extends Model
{
    protected $guarded = [];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'credentials' => 'encrypted:array', 'tested_at' => 'datetime'];
    }
}
