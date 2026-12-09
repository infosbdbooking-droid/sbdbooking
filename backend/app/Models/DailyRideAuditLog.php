<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyRideAuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'daily_ride_audit_logs';

    protected $fillable = [
        'entity_type',
        'entity_id',
        'action',
        'description',
        'payload_json',
        'performed_by',
        'created_at',
    ];

    protected $casts = [
        'payload_json' => 'array',
        'created_at' => 'datetime',
    ];

    public static function record(string $entityType, int $entityId, string $action, string $description, ?array $payload = null, ?string $performedBy = null): void
    {
        static::create([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $action,
            'description' => $description,
            'payload_json' => $payload,
            'performed_by' => $performedBy ?? (auth()->user()->name ?? 'System'),
            'created_at' => now(),
        ]);
    }
}
