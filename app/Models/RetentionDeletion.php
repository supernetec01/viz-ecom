<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetentionDeletion extends Model
{
    protected $primaryKey = 'application_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];
}
