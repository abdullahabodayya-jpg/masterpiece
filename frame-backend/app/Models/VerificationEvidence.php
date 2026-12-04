<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class VerificationEvidence extends Model
{
    use HasUuids;

    protected $table = 'verification_evidence';

    public const UPDATED_AT = null;

    protected $hidden = ['storage_key'];
}
