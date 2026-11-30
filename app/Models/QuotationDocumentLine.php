<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Sale\Models\OrderLine;
use Webkul\Sale\Models\Quotation;

class QuotationDocumentLine extends Model
{
    protected $fillable = ['quotation_id', 'quotation_line_id', 'kind', 'document_id', 'document_line_id', 'snapshot'];

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function quotationLine(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class);
    }

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }
}
