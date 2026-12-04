<?php

namespace App\Models;

use App\Enums\VerificationStatus;
use App\Models\Concerns\RetainsDomainHistory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EditorVerificationRequest extends Model
{
    use HasFactory, HasUuids, RetainsDomainHistory;

    protected $hidden = ['document_type', 'document_file_name', 'document_storage_key', 'reviewed_by_user_id', 'decision_notes'];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            'status' => VerificationStatus::class,
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'application' => 'array',
            'valid_until' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'editor_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(ContentType::class, 'specialty_id');
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(VerificationCriterion::class, 'criteria_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(VerificationEvidence::class, 'request_id');
    }
}
