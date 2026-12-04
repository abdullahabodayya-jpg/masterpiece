<?php

namespace Database\Factories;

use App\Models\EditorVerificationRequest;
use App\Models\VerificationCriterion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<EditorVerificationRequest>
 */
class EditorVerificationRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'editor_id' => User::factory()->editor(),
        ];
    }

    public function approvedFor(string $specialty): static
    {
        return $this->state(function () use ($specialty) {
            $criterion = VerificationCriterion::query()->where('specialty_id', $specialty)->where('version', 'synthetic-test')->first();
            if (! $criterion) {
                $criterion = new VerificationCriterion;
                $criterion->forceFill([
                    'id' => (string) Str::uuid(), 'specialty_id' => $specialty, 'version' => 'synthetic-test',
                    'requirements' => [], 'published_at' => now(), 'synthetic' => true,
                ])->save();
            }

            return ['specialty_id' => $specialty, 'criteria_id' => $criterion->id, 'status' => 'approved', 'decided_at' => now()];
        });
    }
}
