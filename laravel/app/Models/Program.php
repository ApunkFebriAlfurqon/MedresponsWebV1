<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nama
 * @property string|null $deskripsi
 * @property string|null $image
 */
class Program extends Model
{
    protected $fillable = [
        'nama',
        'deskripsi',
        'image',
    ];
}
