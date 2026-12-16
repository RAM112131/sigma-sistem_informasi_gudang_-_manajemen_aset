<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

trait Loggable
{
    
    protected static function bootLoggable(): void
    {

        static::created(function ($model) {
            static::logActivity($model, 'created');
        });

        static::updated(function ($model) {
            static::logActivity($model, 'updated');
        });

        static::deleted(function ($model) {
            static::logActivity($model, 'deleted');
        });
    }

    
    protected static function logActivity($model, string $action): void
    {

        $causer = Auth::user();
        $causerType = $causer !== null ? get_class($causer) : null;
        $causerId = $causer?->id;


        $ipAddress = Request::ip();
        $userAgent = Request::header('User-Agent');


        $description = static::getDescriptionForAction($action, $model);


        $changes = null;
        if ($action === 'updated' && $model instanceof Model) {
            $changes = [
                'sebelum' => static::sanitizeAttributes($model, $model->getOriginal()),
                'sesudah' => static::sanitizeAttributes($model, $model->getAttributes()),
            ];
        }


        AuditLog::create([
            'causer_type' => $causerType,
            'causer_id' => $causerId,
            'action' => $action,
            'subject_type' => get_class($model),
            'subject_id' => $model->getKey(),
            'description' => $description,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'changes' => $changes !== null ? json_encode($changes) : null,
        ]);
    }

    
    private static function sanitizeAttributes(Model $model, array $attributes): array
    {
        return array_diff_key($attributes, array_flip($model->getHidden()));
    }

    
    protected static function getDescriptionForAction(string $action, $model): string
    {
        $modelClass = class_basename($model);

        return match ($action) {
            'created' => "Menambahkan {$modelClass} baru",
            'updated' => "Mengubah {$modelClass}",
            'deleted' => "Menghapus {$modelClass}",
            default => "{$action} {$modelClass}",
        };
    }
}
