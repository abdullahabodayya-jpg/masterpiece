<?php

namespace App\Services\Verification;

use App\Enums\VerificationStatus as Status;
use App\Models\EditorVerificationRequest as Application;
use App\Models\EditingTool;
use App\Models\User;
use App\Models\VerificationCriterion;
use App\Models\VerificationEvidence;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SpecialtyVerification
{
    public const SECTIONS = ['personal', 'background', 'specialties', 'software', 'evidence'];

    public function __construct(private MarketplaceAccess $access, private VerificationService $legacy) {}

    public function start(User $editor, string $specialty): Application
    {
        return $this->access->lockAccounts($editor, [], function (User $owner) use ($specialty) {
            $this->legacy->editor($owner);
            $existing = $owner->editorVerificationRequests()->where('specialty_id', $specialty)->first();
            if ($existing) {
                return $existing;
            }
            $criterion = VerificationCriterion::query()->where('specialty_id', $specialty)
                ->where('published_at', '<=', now())->orderByDesc('published_at')->orderByDesc('id')->firstOrFail();
            $this->allowCriteria($criterion);
            $profile = $owner->load(['contentTypes', 'editingTools']);
            $application = $owner->editorVerificationRequests()->make();
            $application->forceFill([
                'specialty_id' => $specialty, 'criteria_id' => $criterion->id,
                'application' => [
                    'display_name' => $profile->display_name ?: $profile->name,
                    'professional_title' => $profile->professional_title, 'bio' => $profile->bio,
                    'experience_level' => $profile->experience_level?->value,
                    'years_of_experience' => $profile->years_of_experience,
                    'availability' => (bool) $profile->is_open_to_work,
                    'tools' => $profile->editingTools->map(fn ($tool) => ['id' => $tool->id, 'proficiency' => null])->values()->all(),
                ],
            ])->save();
            return $application;
        });
    }

    public function edit(User $editor, string $id, int $revision, int $step, array $fields): Application
    {
        return $this->ownedWrite($editor, $id, function (Application $request) use ($revision, $step, $fields) {
            $this->editable($request);
            abort_unless($request->revision === $revision, 409, 'Reload the application before saving again.');
            $request->application = $fields;
            $request->draft_step = $step;
            $request->revision++;
            $request->save();
            return $request;
        });
    }

    public function upload(User $editor, string $id, UploadedFile $file, ?string $criterion): Application
    {
        $this->legacy->editor($editor);
        $request = $editor->editorVerificationRequests()->whereNotNull('specialty_id')->findOrFail($id);
        $this->editable($request);
        $key = 'verification-evidence/'.Str::uuid();
        $disk = Storage::disk('local');
        abort_unless($disk->putFileAs('verification-evidence', $file, basename($key), ['visibility' => 'private']) === $key, 503);

        try {
            return $this->ownedWrite($editor, $id, function (Application $request) use ($file, $key, $criterion) {
                $this->editable($request);
                $this->allowCriteria($request->criterion);
                $known = array_column($request->criterion->requirements['evidence'] ?? [], 'key');
                if ($criterion !== null && ! in_array($criterion, $known, true)) {
                    throw ValidationException::withMessages(['criterion' => 'Choose a criterion that belongs to this specialty.']);
                }
                abort_if($request->evidence()->whereNull('removed_at')->count() >= 12, 422, 'An application can have up to 12 current attachments.');
                $evidence = $request->evidence()->make();
                $evidence->forceFill([
                    'criterion' => $criterion, 'name' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 240, ''),
                    'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'storage_key' => $key,
                ])->save();
                return $request;
            });
        } catch (Throwable $exception) {
            $disk->delete($key);
            throw $exception;
        }
    }

    public function remove(User $editor, string $id, string $attachment): Application
    {
        return $this->ownedWrite($editor, $id, function (Application $request) use ($attachment) {
            $this->editable($request);
            $file = $request->evidence()->whereNull('removed_at')->findOrFail($attachment);
            $file->forceFill(['removed_at' => now()])->save();
            return $request;
        });
    }

    public function submit(User $editor, string $id, int $revision): Application
    {
        return $this->ownedWrite($editor, $id, function (Application $request, User $owner) use ($revision) {
            $this->editable($request);
            abort_unless($request->revision === $revision, 409, 'Reload the application before submitting.');
            $this->allowCriteria($request->criterion);
            abort_unless($request->criterion->published() && $request->specialty !== null, 409, 'Published criteria are unavailable.');
            $errors = $this->missing($request);
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            $files = $request->evidence()->whereNull('removed_at')->get();
            $disk = Storage::disk('local');
            foreach ($files as $file) {
                abort_unless($disk->exists($file->storage_key), 409, 'An attachment is unavailable. Replace it before submitting.');
            }
            $request->evidence()->whereNull('removed_at')->whereNull('retained_at')->update(['retained_at' => now()]);
            $request->forceFill([
                'status' => Status::Pending, 'revision' => $request->revision + 1,
                'submitted_at' => now(), 'reviewed_by_user_id' => null,
                'decision_notes' => null, 'decided_at' => null,
            ])->save();
            $portfolio = $owner->portfolioProjects()->whereIn('id', $request->application['portfolio_ids'] ?? [])
                ->get(['id', 'title', 'description', 'external_url'])->toArray();
            $this->history($request, $owner, 'submitted', snapshot: [
                'application' => $request->application,
                'criteria' => $request->criterion->only(['version', 'requirements', 'validity_days']),
                'evidence' => $files->map->only(['id', 'criterion', 'name', 'mime', 'size'])->all(),
                'catalogs' => [
                    'skills' => DB::table('verification_skills')->whereIn('id', $request->application['skills'] ?? [])->get(['id', 'name']),
                    'tools' => EditingTool::withTrashed()->whereIn('id', array_column($request->application['tools'] ?? [], 'id'))->get(['id', 'name']),
                    'portfolio' => $portfolio,
                ],
                'declaration' => 'The information is accurate and I am authorized to share the supporting material.',
            ]);
            return $request;
        });
    }

    public function decide(User $reviewer, string $id, array $input): Application
    {
        $this->legacy->reviewer($reviewer);
        $candidate = Application::whereNotNull('specialty_id')->findOrFail($id);
        return $this->access->lockAccounts($reviewer, [$candidate->editor_id], function (User $actor) use ($candidate, $input) {
            $this->legacy->reviewer($actor);
            $request = Application::lockForUpdate()->findOrFail($candidate->id);
            abort_if($request->editor_id === $actor->id, 403);
            abort_unless($request->revision === $input['revision'], 409, 'Reload the application before deciding.');
            $action = $input['action'];
            if ($action === 'claim') {
                abort_unless($request->status === Status::Pending && $request->reviewed_by_user_id === null, 409);
                $request->forceFill(['status' => Status::UnderReview, 'reviewed_by_user_id' => $actor->id])->save();
            } else {
                $this->assigned($actor, $request);
                if ($action === 'revoke') {
                    abort_unless($request->status === Status::Approved && $request->revoked_at === null, 409);
                    $request->revoked_at = now();
                } else {
                    abort_unless($request->status === Status::UnderReview, 409);
                    $request->status = match ($action) {
                        'approve' => Status::Approved, 'reject' => Status::Rejected, 'request_evidence' => Status::NeedsChanges,
                    };
                    $request->decided_at = now();
                    if ($action === 'request_evidence') {
                        $request->draft_step = array_search($input['sections'][0], self::SECTIONS, true);
                    }
                    if ($action === 'approve') {
                        $this->allowCriteria($request->criterion);
                        abort_unless($request->specialty !== null, 409);
                        foreach ($request->evidence()->whereNull('removed_at')->whereNotNull('retained_at')->get() as $file) {
                            abort_unless(Storage::disk('local')->exists($file->storage_key), 409, 'Submitted evidence is unavailable.');
                        }
                        if ($request->criterion->validity_days !== null) {
                            $request->valid_until = now()->addDays($request->criterion->validity_days);
                        }
                    }
                }
                $request->decision_notes = $input['reason'];
                $request->save();
            }
            $this->history($request, $actor, $action, $input['reason'] ?? null, $input['sections'] ?? null);
            return $request;
        });
    }

    public function assigned(User $staff, Application $request): void
    {
        $this->legacy->reviewer($staff);
        abort_unless($request->reviewed_by_user_id === $staff->id && $staff->id !== $request->editor_id, 403);
    }

    public function missing(Application $request): array
    {
        $errors = [];
        foreach ($request->criterion->requirements['fields'] ?? [] as $field) {
            $value = $request->application[$field] ?? null;
            if ($value === null || $value === [] || (is_string($value) && trim($value) === '')) {
                $errors[$field] = 'This field is required by the specialty criteria.';
            }
        }
        $keys = $request->evidence()->whereNull('removed_at')->pluck('criterion')->all();
        foreach ($request->criterion->requirements['evidence'] ?? [] as $item) {
            if ($item['required'] && ! in_array($item['key'], $keys, true)) {
                $errors['evidence.'.$item['key']] = 'Upload evidence for '.$item['label'].'.';
            }
        }
        return $errors;
    }

    public function download(VerificationEvidence $file)
    {
        $disk = Storage::disk('local');
        abort_unless(preg_match('~^verification-evidence/[a-f0-9-]{36}$~D', $file->storage_key) && $disk->exists($file->storage_key), 404);
        return $disk->download($file->storage_key, $file->name, [
            'Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function ownedWrite(User $editor, string $id, callable $action): Application
    {
        return $this->access->lockAccounts($editor, [], function (User $owner) use ($id, $action) {
            $this->legacy->editor($owner);
            $request = $owner->editorVerificationRequests()->whereNotNull('specialty_id')->lockForUpdate()->findOrFail($id);
            return $action($request, $owner);
        });
    }

    private function editable(Application $request): void
    {
        abort_unless(in_array($request->status, [Status::Draft, Status::NeedsChanges], true), 409, 'This application is not editable.');
    }

    private function allowCriteria(VerificationCriterion $criterion): void
    {
        abort_unless($criterion->synthetic ? app()->environment('local', 'testing') : config('verification.real_evidence'), 403,
            'Evidence collection is unavailable for these criteria.');
    }

    private function history(Application $request, User $actor, string $action, ?string $reason = null, ?array $sections = null, ?array $snapshot = null): void
    {
        $request->getConnection()->table('verification_history')->insert([
            'id' => (string) Str::uuid(), 'request_id' => $request->id, 'actor_id' => $actor->id,
            'criteria_id' => $request->criteria_id, 'revision' => $request->revision,
            'action' => $action, 'reason' => $reason, 'sections' => $sections === null ? null : json_encode($sections, JSON_THROW_ON_ERROR),
            'snapshot' => $snapshot === null ? null : json_encode($snapshot, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}
