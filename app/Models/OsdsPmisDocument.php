<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class OsdsPmisDocument extends Model
{
    protected $fillable = [
        'school_division',
        'fiscal_year',
        'cell_data',
        'uploaded_file_path',
        'uploaded_file_name',
        'uploaded_file_size',
        'uploaded_at',
        'updated_by',
    ];

    protected $casts = [
        'fiscal_year' => 'integer',
        'cell_data' => 'array',
        'uploaded_file_size' => 'integer',
        'uploaded_at' => 'datetime',
    ];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    protected static function booted(): void
    {
        static::deleting(function (OsdsPmisDocument $document): void {
            if ($document->uploaded_file_path !== null) {
                Storage::disk('local')->delete($document->uploaded_file_path);
            }
        });
    }
}
