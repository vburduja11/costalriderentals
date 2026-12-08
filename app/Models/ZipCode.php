<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Florida ZIP centre from the free US Census ZCTA gazetteer (no paid map service).
 *
 * @property string $zip
 * @property string|null $city
 * @property string $latitude
 * @property string $longitude
 */
class ZipCode extends Model
{
    protected $primaryKey = 'zip';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];
}
