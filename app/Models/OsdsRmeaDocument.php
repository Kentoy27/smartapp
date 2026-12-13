<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OsdsRmeaDocument extends Model
{
    protected $fillable = [
        'school_division',
        'fiscal_year',
        'quarter',
        'cell_data',
        'uploaded_file_path',
        'uploaded_file_name',
    ];

    protected $casts = [
        'fiscal_year' => 'integer',
        'quarter' => 'integer',
        'cell_data' => 'array',
    ];
}
