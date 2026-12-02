<?php

namespace App\Models\Collections;

use Illuminate\Database\Eloquent\Model;

class CollectionReceivingOperationAuthorization extends Model
{
    protected $table = 'collection_receiving_operation_authorizations';

    protected $guarded = [];

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $casts = ['approved_revision_set' => 'array', 'source_generation' => 'integer', 'authorized_subject_version' => 'integer', 'approved_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
}
