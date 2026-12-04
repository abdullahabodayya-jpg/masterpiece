<?php

namespace App\Http\Controllers\Api\V1\Verification;

use App\Enums\EditorExperienceLevel;
use App\Enums\VerificationStatus;
use App\Http\Requests\Verification\VerificationUploadRequest;
use App\Models\ContentType;
use App\Models\EditingTool;
use App\Models\EditorVerificationRequest as Application;
use App\Models\VerificationCriterion;
use App\Services\Verification\SpecialtyVerification;
use App\Services\Verification\VerificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class VerificationCenterController
{
    public function __construct(private SpecialtyVerification $workflow, private VerificationService $legacy) {}

    public function index(Request $request)
    {
        $editor = $request->user();
        $this->legacy->editor($editor);
        $published = VerificationCriterion::where('published_at', '<=', now())
            ->orderByDesc('published_at')->orderByDesc('id')->get()->unique('specialty_id')->keyBy('specialty_id');

        return response()->json(['data' => [
            'specialties' => ContentType::orderBy('name')->get(['id', 'name'])->map(fn ($category) => [
                'id' => $category->id, 'name' => $category->name,
                'criteria' => $published->get($category->id)?->only(['version', 'synthetic']),
            ]),
            'applications' => $editor->editorVerificationRequests()->whereNotNull('specialty_id')->with(['specialty', 'criterion'])->get()
                ->map(fn (Application $application) => $this->summary($application)),
            'legacy' => $editor->editorVerificationRequests()->whereNull('specialty_id')->orderByDesc('created_at')
                ->get(['id', 'status', 'submitted_at', 'decided_at']),
            'skills' => DB::table('verification_skills')->orderBy('name')->get(['id', 'name']),
            'tools' => EditingTool::orderBy('name')->get(['id', 'name']),
            'portfolio' => $editor->portfolioProjects()->where('sample_type', 'external')->orderByDesc('created_at')->get(['id', 'title', 'external_url']),
            'profile_specialties' => $editor->contentTypes()->pluck('content_types.id'),
        ]]);
    }

    public function start(Request $request)
    {
        $input = $request->validate(['specialty_id' => ['required', 'uuid', Rule::exists('content_types', 'id')->whereNull('deleted_at')]]);
        return $this->detail($this->workflow->start($request->user(), $input['specialty_id']));
    }

    public function show(Request $request, string $application)
    {
        return $this->detail($this->owned($request, $application));
    }

    public function update(Request $request, string $application)
    {
        $input = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'step' => ['required', 'integer', 'between:0,5'],
            'application' => ['required', 'array:display_name,professional_title,bio,experience_level,years_of_experience,work_history,skills,tools,availability,preferences,portfolio_ids,external_url'],
            'application.display_name' => ['nullable', 'string', 'max:255'],
            'application.professional_title' => ['nullable', 'string', 'max:255'],
            'application.bio' => ['nullable', 'string', 'max:5000'],
            'application.experience_level' => ['nullable', Rule::enum(EditorExperienceLevel::class)],
            'application.years_of_experience' => ['nullable', 'integer', 'between:0,65535'],
            'application.work_history' => ['nullable', 'string', 'max:5000'],
            'application.skills' => ['sometimes', 'array', 'list', 'max:50'],
            'application.skills.*' => ['required', 'uuid', 'distinct', 'exists:verification_skills,id'],
            'application.tools' => ['sometimes', 'array', 'list', 'max:50'],
            'application.tools.*' => ['required', 'array:id,proficiency'],
            'application.tools.*.id' => ['required', 'uuid', 'distinct', Rule::exists('editing_tools', 'id')->whereNull('deleted_at')],
            'application.tools.*.proficiency' => ['nullable', Rule::in(['beginner', 'intermediate', 'advanced', 'expert'])],
            'application.availability' => ['nullable', 'boolean'],
            'application.preferences' => ['nullable', 'string', 'max:1000'],
            'application.portfolio_ids' => ['sometimes', 'array', 'list', 'max:30'],
            'application.portfolio_ids.*' => ['required', 'uuid', 'distinct', Rule::exists('portfolio_projects', 'id')
                ->where('editor_id', $request->user()->id)->where('sample_type', 'external')->whereNull('deleted_at')],
            'application.external_url' => ['nullable', 'url:http,https', 'max:512'],
        ]);
        return $this->detail($this->workflow->edit($request->user(), $application, $input['revision'], $input['step'], $input['application']));
    }

    public function upload(VerificationUploadRequest $request, string $application)
    {
        return $this->detail($this->workflow->upload($request->user(), $application, $request->file('document'), $request->validated('criterion')));
    }

    public function remove(Request $request, string $application, string $attachment)
    {
        return $this->detail($this->workflow->remove($request->user(), $application, $attachment));
    }

    public function download(Request $request, string $application, string $attachment)
    {
        $record = $this->owned($request, $application);
        return $this->workflow->download($record->evidence()
            ->where(fn ($query) => $query->whereNull('removed_at')->orWhereNotNull('retained_at'))->findOrFail($attachment));
    }

    public function submit(Request $request, string $application)
    {
        $input = $request->validate(['revision' => ['required', 'integer', 'min:0'], 'declaration' => ['accepted']]);
        return $this->detail($this->workflow->submit($request->user(), $application, $input['revision']));
    }

    public function queue(Request $request)
    {
        $staff = $request->user();
        $this->legacy->reviewer($staff);
        return response()->json(Application::whereNotNull('specialty_id')
            ->where(fn ($query) => $query->where('reviewed_by_user_id', $staff->id)
                ->orWhere(fn ($waiting) => $waiting->whereNull('reviewed_by_user_id')->where('status', VerificationStatus::Pending->value)))
            ->with(['specialty', 'criterion'])->orderByDesc('submitted_at')->paginate(30)->through(fn ($item) => $this->summary($item)));
    }

    public function review(Request $request, string $application)
    {
        $record = $this->reviewRecord($request, $application);
        return $this->detail($record, staff: true);
    }

    public function reviewDownload(Request $request, string $application, string $attachment)
    {
        $record = $this->reviewRecord($request, $application);
        return $this->workflow->download($record->evidence()->whereNotNull('retained_at')->findOrFail($attachment));
    }

    public function decide(Request $request, string $application)
    {
        $input = $request->validate([
            'action' => ['required', Rule::in(['claim', 'approve', 'reject', 'request_evidence', 'revoke'])],
            'revision' => ['required', 'integer', 'min:0'],
            'reason' => ['required_unless:action,claim', 'nullable', 'string', 'max:5000'],
            'sections' => ['required_if:action,request_evidence', 'array', 'list', 'max:5'],
            'sections.*' => ['distinct', Rule::in(SpecialtyVerification::SECTIONS)],
        ]);
        return $this->detail($this->workflow->decide($request->user(), $application, $input), staff: true);
    }

    private function owned(Request $request, string $id): Application
    {
        $editor = $request->user();
        $this->legacy->editor($editor);
        return $editor->editorVerificationRequests()->whereNotNull('specialty_id')->findOrFail($id);
    }

    private function reviewRecord(Request $request, string $id): Application
    {
        $this->legacy->reviewer($request->user());
        $record = Application::whereNotNull('specialty_id')->findOrFail($id);
        $this->workflow->assigned($request->user(), $record);
        return $record;
    }

    private function summary(Application $record): array
    {
        $status = $record->revoked_at ? 'revoked' : $record->status->value;
        if ($status === 'approved' && $record->valid_until?->lte(now())) {
            $status = 'expired';
        }
        return [
            ...$record->only(['id', 'specialty_id', 'submitted_at', 'valid_until', 'revision', 'draft_step']),
            'specialty' => $record->specialty?->name,
            'criteria_version' => $record->criterion->version,
            'status' => $status,
        ];
    }

    private function detail(Application $record, bool $staff = false)
    {
        $history = DB::table('verification_history')->where('request_id', $record->id)->orderBy('created_at')->orderBy('revision')->get()
            ->map(fn ($entry) => [
                'action' => $entry->action, 'reason' => $entry->reason, 'revision' => $entry->revision,
                'sections' => json_decode($entry->sections ?? '[]', true), 'at' => $entry->created_at,
                'snapshot' => json_decode($entry->snapshot ?? 'null', true),
                ...($staff ? ['actor_id' => $entry->actor_id] : []),
            ]);
        $files = $record->evidence();
        $staff ? $files->whereNotNull('retained_at') : $files->whereNull('removed_at');

        return response()->json(['data' => [
            ...$this->summary($record),
            'application' => $staff ? null : $record->application,
            'requirements' => $record->criterion->requirements,
            'synthetic' => $record->criterion->synthetic,
            'missing' => $staff ? [] : $this->workflow->missing($record),
            'evidence' => $files->get(['id', 'criterion', 'name', 'mime', 'size']),
            'history' => $history,
        ]])->header('Cache-Control', 'private, no-store');
    }
}
