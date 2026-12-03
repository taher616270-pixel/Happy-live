<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * AdminQueryLog Model
 * 
 * Tracks performance metrics for admin grid queries
 * - Query duration
 * - Rows examined and returned
 * - Table names
 * - Timestamps for trend analysis
 */
class AdminQueryLog extends Model
{
    use HasFactory;

    protected $table = 'admin_query_logs';

    protected $fillable = [
        'table_name',
        'query_duration',
        'rows_examined',
        'rows_returned',
        'query_hash',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'query_duration' => 'float',
        'rows_examined' => 'integer',
        'rows_returned' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
