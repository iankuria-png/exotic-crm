<?php

namespace App\Models\Collections;

use Illuminate\Database\Eloquent\Model;

class CollectionReceivingNoticeDismissal extends Model
{
    protected $table = 'collection_receiving_notice_dismissals';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['incident_revision' => 'integer', 'dismissed_at' => 'datetime'];
}
