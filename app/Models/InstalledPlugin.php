<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A plugin zip that was installed into storage/app/plugins/{id}. Activation is separate from
 * install: inactive (or uninstalled) plugins contribute nothing to poll, discovery, or UI.
 *
 * @property string $id
 * @property string $name
 * @property string $version
 * @property string|null $description
 * @property bool $active
 */
class InstalledPlugin extends Model
{
    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'name', 'version', 'description', 'active'];

    protected $casts = [
        'active' => 'boolean',
    ];
}
