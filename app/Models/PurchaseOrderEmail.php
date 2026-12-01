<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrderEmail extends Model
{
    protected $guarded = [];

    protected $hidden = ['pdf', 'snapshot'];

    protected function casts(): array
    {
        return ['snapshot' => 'encrypted:array', 'pdf' => 'encrypted', 'sent_at' => 'datetime'];
    }
}
