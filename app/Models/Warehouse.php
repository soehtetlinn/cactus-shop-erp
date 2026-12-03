<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    protected $fillable = ['code', 'name', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];

    public static function defaultId(): int
    {
        return (int) (static::where('is_default', true)->value('id')
            ?? static::query()->value('id')
            ?? static::create(['code' => 'MAIN', 'name' => 'Main warehouse', 'is_default' => true])->id);
    }
}
