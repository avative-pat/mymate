<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Maps a plugin-scoped external id (e.g. SMx OLT/ONT) to a discovery candidate and/or device.
 *
 * @property int $id
 * @property string $plugin_id
 * @property string $external_id
 * @property string|null $kind
 * @property string|null $parent_external_id
 * @property int|null $device_id
 * @property int|null $discovery_candidate_id
 * @property array<string, mixed>|null $meta
 */
class PluginExternalLink extends Model
{
    protected $fillable = [
        'plugin_id', 'external_id', 'kind', 'parent_external_id',
        'device_id', 'discovery_candidate_id', 'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(DiscoveryCandidate::class, 'discovery_candidate_id');
    }
}
