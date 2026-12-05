<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LocationSyncRun extends Model
{
    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'queued', 'message' => 'Waiting for the background scheduler.',
        'processed_pages' => 0, 'estimated_total_pages' => 1, 'countries_total' => 0,
        'countries_processed' => 0, 'zipcodes_processed' => 0,
    ];

    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function progressData(): array
    {
        $elapsed = $this->started_at ? max(0, (int) $this->started_at->diffInSeconds($this->finished_at ?? now())) : 0;
        $pages = max(1, $this->estimated_total_pages, $this->processed_pages);
        $delayed = in_array($this->status, ['queued', 'running']) && $this->updated_at->lt(now()->subMinutes(3));
        $secondsPerPage = max(1.1, $this->processed_pages ? $elapsed / $this->processed_pages : 1.1);
        $remaining = $this->status === 'queued' ? (int) ceil($pages * 1.1) : (int) ceil(max(0, $pages - $this->processed_pages) * $secondsPerPage + 10);

        return [
            'id' => $this->id, 'status' => $this->status, 'message' => $this->message,
            'percent' => $this->status === 'succeeded' ? 100 : min(99, (int) floor($this->processed_pages / $pages * 100)),
            'countries_total' => $this->countries_total, 'countries_processed' => $this->countries_processed,
            'zipcodes_processed' => $this->zipcodes_processed, 'elapsed_seconds' => $elapsed,
            'estimated_remaining_seconds' => $delayed || ! in_array($this->status, ['queued', 'running']) ? null : $remaining,
            'delayed' => $delayed, 'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }
}
