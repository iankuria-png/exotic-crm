<?php

namespace App\Models\Collections;

use Illuminate\Database\Eloquent\Model;

class CollectionReceivingIncident extends Model
{
    protected $table = 'collection_receiving_incidents';

    protected $guarded = [];

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $casts = ['revision' => 'integer', 'severity' => 'integer', 'active_slot' => 'integer', 'last_signal_active' => 'boolean', 'manual_approved_revision_set' => 'array', 'review_note' => 'encrypted', 'first_observed_at' => 'datetime', 'last_observed_at' => 'datetime', 'last_failure_at' => 'datetime', 'resolved_at' => 'datetime', 'manual_approved_at' => 'datetime', 'manual_until' => 'datetime'];
}
