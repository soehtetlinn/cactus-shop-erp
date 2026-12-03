<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportLog extends Model
{
    protected $fillable = ['entity', 'file_name', 'source', 'rows_imported', 'rows_skipped', 'status', 'message', 'user_id'];

    protected $casts = [
        'rows_imported' => 'integer',
        'rows_skipped' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
