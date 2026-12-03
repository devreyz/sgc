<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentPresetActivation extends Model
{
    protected $fillable = ['tenant_id', 'document_preset_id', 'activated_by', 'type_key', 'scope'];

    public function preset(): BelongsTo
    {
        return $this->belongsTo(DocumentPreset::class, 'document_preset_id');
    }
}
