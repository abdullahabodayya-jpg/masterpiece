<?php

namespace App\Http\Controllers\Api\V1\Verification;

use App\Http\Requests\Marketplace\CatalogRequest;
use App\Http\Resources\Verification\VerificationResource;
use App\Models\EditorVerificationRequest;
use App\Services\Verification\VerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class VerificationController
{
    public function __construct(private readonly VerificationService $verification) {}

    public function store(Request $request): JsonResponse
    {
        $this->verification->editor($request->user());
        abort(410, 'Start a specialty application in the verification center.');
    }

    public function index(CatalogRequest $request): JsonResponse
    {
        $editor = $request->user('sanctum');
        $this->verification->editor($editor);

        return $request->page($editor->editorVerificationRequests()->whereNull('specialty_id'), VerificationResource::class);
    }

    public function status(Request $request): JsonResponse
    {
        $editor = $request->user('sanctum');
        $this->verification->editor($editor);

        return response()->json(['data' => [
            'status' => $editor->editorVerificationRequests()->whereNull('specialty_id')->orderByDesc('created_at')->orderByDesc('id')->first(['status'])?->status->value,
            'latest_decision' => $this->verification->current($editor),
            'account_status' => $editor->status->value,
        ]]);
    }

    public function show(Request $request, string $verificationId): VerificationResource
    {
        return new VerificationResource($this->owned($request, $verificationId));
    }

    public function document(Request $request, string $verificationId): StreamedResponse
    {
        return $this->verification->download($this->owned($request, $verificationId));
    }

    public function queue(CatalogRequest $request): JsonResponse
    {
        $this->verification->reviewer($request->user('sanctum'));

        return $request->page(EditorVerificationRequest::query()->whereNull('specialty_id'), VerificationResource::class);
    }

    public function review(Request $request, string $verificationId): VerificationResource
    {
        return new VerificationResource($this->forReview($request, $verificationId));
    }

    public function reviewDocument(Request $request, string $verificationId): StreamedResponse
    {
        $record = $this->forReview($request, $verificationId);
        abort_unless($record->reviewed_by_user_id === $request->user()->id, 403);
        return $this->verification->download($record);
    }

    public function decide(Request $request, string $verificationId): VerificationResource
    {
        $this->forReview($request, $verificationId);
        abort(410, 'Decisions require an assigned specialty application.');
    }

    private function owned(Request $request, string $id): EditorVerificationRequest
    {
        $editor = $request->user('sanctum');
        $this->verification->editor($editor);

        return $editor->editorVerificationRequests()->whereNull('specialty_id')->findOrFail($id);
    }

    private function forReview(Request $request, string $id): EditorVerificationRequest
    {
        $this->verification->reviewer($request->user('sanctum'));

        return EditorVerificationRequest::query()->whereNull('specialty_id')->findOrFail($id);
    }
}
