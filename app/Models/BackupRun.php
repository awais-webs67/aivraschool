<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One backup: what was saved, where, its size and checksum, and whether it worked. */
class BackupRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'encrypted' => 'boolean', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'started_by');
    }

    public function sizeLabel(): string
    {
        $bytes = (float) $this->size;
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($bytes < 1024 || $unit === 'GB') {
                return ($unit === 'B' ? (int) $bytes : number_format($bytes, 1)).' '.$unit;
            }
            $bytes /= 1024;
        }

        return '';
    }
}
