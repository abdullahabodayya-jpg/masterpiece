<?php

namespace Tests\Feature\Verification;

use App\Models\EditorVerificationRequest;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

final class VerificationTest extends VerificationTestCase
{
    public function test_legacy_verification_is_readable_but_cannot_grant_specialty_eligibility(): void
    {
        Storage::fake('local');
        $editor = User::factory()->editor()->create(['status' => 'pending_verification']);
        $admin = User::factory()->admin()->create();
        $key = 'editor-verification/00000000-0000-4000-8000-000000000001.pdf';
        Storage::disk('local')->put($key, "%PDF-1.4\n%%EOF\n");
        $record = EditorVerificationRequest::factory()->for($editor, 'editor')->create([
            'status' => 'approved', 'decided_at' => now(), 'reviewed_by_user_id' => $admin->id,
            'document_type' => 'professional_evidence', 'document_storage_key' => $key,
        ]);
        $path = '/api/v1/verification-requests/'.$record->id;
        $staff = '/api/v1/staff/verification-requests/'.$record->id;
        $this->getJson($path)->assertUnauthorized();
        $this->signIn($editor);
        $this->getJson($path)->assertOk()->assertJsonMissingPath('data.document_storage_key');
        $this->get($path.'/document')->assertOk()->assertDownload('verification-document.pdf');
        $this->postJson('/api/v1/verification-requests')->assertGone();
        $this->getJson('/api/v1/verification-center')->assertJsonPath('data.legacy.0.id', $record->id)
            ->assertJsonCount(0, 'data.applications');
        $this->signIn(User::factory()->admin()->create());
        $this->get($staff.'/document')->assertForbidden();
        $this->signIn($admin);
        $this->get($staff.'/document')->assertOk()->assertDownload();
        $this->postJson($staff.'/decisions', ['decision' => 'approve'])->assertGone();
        $this->assertNull($record->fresh()->specialty_id);
    }
}
