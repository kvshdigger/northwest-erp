<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Webkul\Account\Models\MoveLine;

class CashbookMovement extends MoveLine
{
    public function classification(): HasOne
    {
        return $this->hasOne(CashbookClassification::class, 'move_line_id');
    }
}
