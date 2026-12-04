<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class VerificationCriterion extends Model
{
    use HasUuids;

    protected $table = 'verification_criteria';

    public $timestamps = false;

    protected $casts = ['requirements' => 'array', 'published_at' => 'datetime', 'validity_days' => 'integer'];

    public function published(): bool
    {
        return $this->published_at !== null && $this->published_at->lte(now());
    }
}
