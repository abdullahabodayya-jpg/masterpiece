<?php

namespace Tests\Feature\Auth;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\EditorService;
use App\Models\EditorVerificationRequest;
use App\Models\User;
use App\Models\WorkItem;
use App\Notifications\MarketplaceResetPassword;
use App\Notifications\MarketplaceVerifyEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MarketplaceOnboardingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            $this->markTestSkipped('Run these tests on isolated in-memory SQLite.');
        }

        foreach (['create_users_table', 'create_content_types', 'create_user_content_types', 'create_editing_tools_table', 'create_editor_tools_table', 'create_user_links_table', 'create_portfolio_projects_table', 'create_editor_verification_requests_table', 'create_editor_services_table', 'create_work_items_table', 'create_job_applications_table'] as $migration) {
            $path = glob(database_path("migrations/*_$migration.php"))[0];
            (require $path)->up();
        }
        // SQLite cannot add a table CHECK constraint with ALTER TABLE.
        $connection->statement('CREATE TABLE user_blocks (
            blocker_id TEXT NOT NULL REFERENCES users(id), blockee_id TEXT NOT NULL REFERENCES users(id),
            created_at DATETIME, updated_at DATETIME, deleted_at DATETIME,
            PRIMARY KEY (blocker_id, blockee_id), CHECK (blocker_id <> blockee_id)
        )');
        (require database_path('migrations/2026_12_04_000001_add_specialty_verification.php'))->up();
    }

    public function test_pending_creator_can_edit_own_profile_but_cannot_open_marketplace(): void
    {
        $user = User::factory()->create(['role' => UserRole::Creator, 'status' => AccountStatus::PendingVerification]);
        $category = $this->catalogItem('content_types', 'Documentary');
        $this->actingAs($user)->patchJson('/api/v1/me/profile', ['name' => 'Updated creator', 'display_name' => 'Sample creator', 'bio' => 'Creator profile', 'creator_niche' => 'Travel', 'audience_size' => 42, 'content_type_ids' => [$category]])
            ->assertOk()->assertJsonPath('data.display_name', 'Sample creator');
        $this->actingAs($user->fresh())->getJson('/api/v1/me/profile')->assertOk()->assertJsonPath('data.audience_size', 42)
            ->assertJsonPath('data.content_types.0.id', $category)->assertJsonPath('data.bio', 'Creator profile')->assertJsonPath('data.creator_niche', 'Travel');
        $this->getJson('/api/v1/me')->assertJsonPath('data.name', 'Updated creator');
        $this->getJson('/api/v1/jobs')->assertForbidden();
        $this->getJson('/api/v1/staff/verification-requests')->assertForbidden();
        $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => AccountStatus::Active]);
        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$user->id}/status", [
            'status' => 'active', 'reason' => 'Pending transition test',
        ])->assertConflict();
        $this->assertSame(AccountStatus::PendingVerification, $user->fresh()->status);
    }

    public function test_editor_profile_catalogs_and_external_portfolio_persist(): void
    {
        $category = $this->catalogItem('content_types', 'Editing');
        $tool = $this->catalogItem('editing_tools', 'Test tool');
        $editor = User::factory()->create(['role' => UserRole::Editor, 'status' => AccountStatus::PendingVerification]);
        $sample = ['title' => 'Trailer', 'description' => 'Edited work', 'content_type_id' => $category, 'external_url' => 'https://example.test/work'];
        $this->actingAs($editor)->patchJson('/api/v1/me/profile', [
            'bio' => 'Independent editor', 'professional_title' => 'Video editor', 'experience_level' => 'intermediate',
            'content_type_ids' => [$category], 'editing_tool_ids' => [$tool], 'years_of_experience' => 3, 'is_open_to_work' => false,
        ])->assertOk()->assertJsonPath('data.editing_tools.0.id', $tool);
        $this->actingAs($editor->fresh())->getJson('/api/v1/me/profile')->assertOk()
            ->assertJsonPath('data.content_types.0.id', $category)->assertJsonPath('data.is_open_to_work', false)
            ->assertJsonPath('data.professional_title', 'Video editor')->assertJsonPath('data.years_of_experience', 3);
        $this->postJson('/api/v1/me/portfolio-items', $sample)->assertForbidden();

        $active = User::factory()->create(['role' => UserRole::Editor, 'status' => AccountStatus::Active]);
        $id = $this->actingAs($active)->postJson('/api/v1/me/portfolio-items', $sample)->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/me/portfolio-items/$id", ['description' => 'Updated sample'])->assertOk();
        $this->getJson('/api/v1/me/portfolio-items')->assertJsonPath('data.0.description', 'Updated sample');
        $this->assertDatabaseHas('portfolio_projects', ['id' => $id, 'sample_type' => 'external']);
        $other = User::factory()->create(['role' => UserRole::Editor, 'status' => AccountStatus::Active]);
        $this->actingAs($other)->patchJson("/api/v1/me/portfolio-items/$id", ['title' => 'Wrong owner'])->assertNotFound();
    }

    public function test_primary_link_selection_is_owner_scoped_and_replaces_previous_selection(): void
    {
        $creator = User::factory()->create(['role' => UserRole::Creator, 'status' => AccountStatus::Active]);
        $this->actingAs($creator);
        $path = '/api/v1/me/profile/links';
        $first = $this->postJson($path, ['url' => 'https://example.test/first', 'title' => 'Channel', 'platform_name' => 'YouTube', 'handle' => '@sample', 'is_primary' => true])
            ->assertCreated()->assertJsonPath('data.handle', '@sample')->json('data.id');
        $second = $this->postJson($path, ['url' => 'https://example.test/second', 'is_primary' => true])
            ->assertCreated()->assertJsonPath('data.is_primary', true)->json('data.id');
        $this->assertDatabaseHas('user_links', ['id' => $first, 'is_primary' => false]);
        $this->patchJson("$path/$first", ['is_primary' => true])->assertOk();
        $this->assertDatabaseHas('user_links', ['id' => $second, 'is_primary' => false]);
        $this->getJson($path)->assertOk()->assertJsonFragment(['platform_name' => 'YouTube', 'title' => 'Channel', 'handle' => '@sample', 'is_primary' => true]);
        $other = User::factory()->create(['role' => UserRole::Creator, 'status' => AccountStatus::Active]);
        $this->actingAs($other)->patchJson("$path/$first", ['is_primary' => true])->assertNotFound();
    }

    private function catalogItem(string $table, string $name): string
    {
        $id = (string) Str::uuid();
        DB::table($table)->insert(['id' => $id, 'name' => $name]);

        return $id;
    }

    public function test_profile_images_are_validated_persist_and_follow_profile_visibility(): void
    {
        Storage::fake('local');
        $owner = User::factory()->creator()->create(['status' => AccountStatus::PendingVerification]);
        $editor = User::factory()->editor()->create();
        $endpoint = '/api/v1/me/profile/images/profile';
        $this->actingAs($owner)->postJson($endpoint, ['image' => UploadedFile::fake()->createWithContent('bad.svg', '<svg/>')])->assertUnprocessable();
        $url = $this->postJson($endpoint, ['image' => $this->png()])->assertOk()->json('data.profile_image_url');
        $this->actingAs($owner->fresh())->getJson('/api/v1/me/profile')->assertJsonPath('data.profile_image_url', $url)->assertJsonMissingPath('data.profile_image_key');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($editor)->get($url)->assertNotFound();
        $cover = $this->postJson('/api/v1/me/profile/images/cover', ['image' => $this->png()])->assertOk()->json('data.cover_image_url');
        $this->get($cover)->assertOk();
        $replacement = $this->actingAs($owner->fresh())->postJson($endpoint, ['image' => $this->png()])->assertOk()->json('data.profile_image_url');
        $this->assertNotSame($url, $replacement);
        $this->assertCount(2, Storage::disk('local')->allFiles('profile-media/images'));
        $this->deleteJson($endpoint)->assertOk()->assertJsonPath('data.profile_image_url', null);
        $this->get($replacement)->assertNotFound();
        $this->assertCount(1, Storage::disk('local')->allFiles('profile-media/images'));
    }

    public function test_uploaded_portfolio_respects_privacy_ownership_and_removal(): void
    {
        Storage::fake('local');
        $owner = User::factory()->editor()->create();
        $viewer = User::factory()->editor()->create();
        $category = $this->catalogItem('content_types', 'Synthetic media');
        $path = '/api/v1/me/portfolio-items';
        $payload = ['title' => 'Test work', 'content_type_id' => $category, 'file' => $this->png()];
        $saved = $this->actingAs($owner)->postJson($path, $payload)->assertCreated()
            ->assertJsonPath('data.is_public', false)->assertJsonPath('data.media_kind', 'image')
            ->assertJsonMissingPath('data.storage_key')->json('data');
        $item = $path.'/'.$saved['id'];
        $this->getJson($path)->assertJsonPath('data.0.media_url', $saved['media_url']);
        $this->get($saved['media_url'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($viewer)->get($saved['media_url'])->assertNotFound();
        $this->postJson($item, ['file' => $this->png()])->assertNotFound();
        $this->deleteJson($item)->assertNotFound();
        $this->actingAs($owner->fresh())->patchJson($item, ['is_public' => true])->assertOk()->assertJsonPath('data.is_public', true);
        $this->actingAs($viewer)->get($saved['media_url'])->assertOk();
        $this->getJson('/api/v1/editors/'.$owner->id.'/portfolio-items')->assertJsonPath('data.0.id', $saved['id']);
        $replacement = $this->actingAs($owner->fresh())->postJson($item, ['file' => $this->png()])->assertOk()->json('data.media_url');
        $this->assertNotSame($saved['media_url'], $replacement);
        $this->assertCount(1, Storage::disk('local')->allFiles('profile-media/portfolio'));
        $this->deleteJson($item)->assertNoContent();
        $this->get($replacement)->assertNotFound();
        $this->assertCount(0, Storage::disk('local')->allFiles('profile-media/portfolio'));
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('synthetic.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAACklEQVR4nGNgAAAAAgABSK+kcQAAAABJRU5ErkJggg==',
            true,
        ));
    }

    public function test_editor_upload_is_private_and_duplicate_submission_is_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => UserRole::Editor, 'status' => AccountStatus::PendingVerification]);
        $category = $this->catalogItem('content_types', 'Synthetic documentary');
        $base = '/api/v1/verification-center/applications';
        $this->actingAs($user)->postJson($base, ['specialty_id' => $category])->assertNotFound();
        $this->publishCriterion($category);
        $id = $this->postJson($base, ['specialty_id' => $category])->assertOk()->json('data.id');
        $this->postJson($base, ['specialty_id' => $category])->assertJsonPath('data.id', $id);
        $path = "$base/$id";
        $fields = ['display_name' => 'Evidence test', 'work_history' => 'Synthetic work history'];
        $this->patchJson($path, ['revision' => 0, 'step' => 4, 'application' => $fields])->assertOk()->assertJsonPath('data.revision', 1);
        $this->getJson($path)->assertJsonPath('data.draft_step', 4)->assertJsonPath('data.application.work_history', 'Synthetic work history');
        $this->patchJson($path, ['revision' => 0, 'step' => 1, 'application' => $fields])->assertConflict();
        $this->postJson("$path/submit", ['revision' => 1, 'declaration' => true])->assertUnprocessable();

        $upload = fn ($name, $criterion) => $this->postJson("$path/evidence", [
            'criterion' => $criterion, 'document' => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF\n"),
        ]);
        $first = $upload('first.pdf', 'sample')->assertOk()->assertJsonMissingPath('data.evidence.0.storage_key')->json('data.evidence.0.id');
        $upload('support.pdf', null)->assertOk()->assertJsonCount(2, 'data.evidence');
        $this->postJson("$path/submit", ['revision' => 1, 'declaration' => true])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->postJson("$path/submit", ['revision' => 2, 'declaration' => true])->assertConflict();
        $this->assertCount(2, Storage::disk('local')->allFiles('verification-evidence'));
        $other = User::factory()->editor()->create();
        $this->actingAs($other)->getJson("$path/evidence/$first")->assertNotFound();
        $staff = "/api/v1/staff/verification-center/$id";
        $this->actingAs($user)->postJson("$staff/decisions", ['action' => 'claim', 'revision' => 2])->assertForbidden();
        $reviewer = User::factory()->admin()->create();
        $secondAdmin = User::factory()->admin()->create();
        $this->actingAs($reviewer)->getJson("$staff/evidence/$first")->assertForbidden();
        $this->postJson("$staff/decisions", ['action' => 'claim', 'revision' => 2])->assertOk()->assertJsonPath('data.status', 'under_review');
        $this->get("$staff/evidence/$first")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($secondAdmin)->getJson($staff)->assertForbidden();
        $this->postJson("$staff/decisions", ['action' => 'approve', 'revision' => 2, 'reason' => 'Not assigned'])->assertForbidden();
        $this->actingAs($reviewer)->postJson("$staff/decisions", ['action' => 'request_evidence', 'revision' => 2, 'reason' => 'Clarify the sample', 'sections' => ['evidence']])
            ->assertOk()->assertJsonPath('data.status', 'needs_changes');
        $this->actingAs($user)->deleteJson("$path/evidence/$first")->assertOk()->assertJsonCount(1, 'data.evidence');
        $upload('replacement.pdf', 'sample')->assertOk();
        $this->postJson("$path/submit", ['revision' => 2, 'declaration' => true])->assertOk()->assertJsonPath('data.revision', 3);
        $this->actingAs($reviewer)->postJson("$staff/decisions", ['action' => 'claim', 'revision' => 3])->assertOk();
        $this->get("$staff/evidence/$first")->assertOk();
        $this->postJson("$staff/decisions", ['action' => 'approve', 'revision' => 3, 'reason' => 'Meets synthetic criteria'])
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.criteria_version', 'synthetic-1');
        $this->assertDatabaseCount('verification_history', 6);
    }

    public static function publicRoles(): array
    {
        return [['creator'], ['editor']];
    }

    #[DataProvider('publicRoles')]
    public function test_public_registration_activates_only_after_valid_signed_confirmation(string $role): void
    {
        Notification::fake();
        Event::fake([Verified::class]);
        config(['mail.default' => 'smtp', 'sanctum.stateful' => ['localhost']]);
        $this->withHeader('Origin', 'http://localhost')->postJson('/api/v1/registrations', [
            'name' => 'Registration test',
            'email' => "$role@example.test",
            'password' => 'disposable-password',
            'password_confirmation' => 'disposable-password',
            'role' => $role,
        ])->assertCreated()->assertJsonPath('data.status', 'pending_verification');
        $user = User::where('email', "$role@example.test")->firstOrFail();
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.email_verified', false);
        $this->postJson('/api/v1/email/verification-notification')->assertNoContent();
        $mail = Notification::sent($user, MarketplaceVerifyEmail::class)->sole()->toMail($user);
        $path = parse_url($mail->actionUrl, PHP_URL_FRAGMENT);

        $this->postJson($this->confirmationPath($user, now()->subMinute()))->assertForbidden();
        $this->postJson($path.'&tampered=1')->assertForbidden();
        $this->postJson($this->confirmationPath($user, now()->addMinute(), 'old@example.test'))->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->postJson($path)->assertNoContent();
        $verifiedAt = $user->fresh()->email_verified_at;
        $this->postJson($path)->assertNoContent();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertTrue($verifiedAt->equalTo($user->fresh()->email_verified_at));
        Event::assertDispatchedTimes(Verified::class, 1);
        $this->assertSame(AccountStatus::Active, $user->fresh()->status);
        $this->actingAs($user->fresh())->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.role', $role);
        $this->assertDatabaseCount('editor_verification_requests', 0);
    }

    public function test_confirmation_rejects_other_accounts_and_does_not_reactivate_or_enable_staff(): void
    {
        $target = User::factory()->creator()->create(['status' => AccountStatus::PendingVerification, 'email_verified_at' => null]);
        $other = User::factory()->creator()->create();
        $this->actingAs($other)->postJson($this->confirmationPath($target, now()->addMinute()))->assertForbidden();
        $this->assertFalse($target->fresh()->hasVerifiedEmail());
        foreach ([AccountStatus::Restricted, AccountStatus::Suspended, AccountStatus::Closed] as $status) {
            $user = User::factory()->editor()->create(['status' => $status, 'email_verified_at' => null]);
            $this->actingAs($user)->postJson($this->confirmationPath($user, now()->addMinute()))->assertForbidden();
            $this->assertSame($status, $user->fresh()->status);
            $this->assertFalse($user->fresh()->hasVerifiedEmail());
        }
        foreach ([UserRole::Admin, UserRole::Support] as $role) {
            $staff = User::factory()->create(['role' => $role, 'status' => AccountStatus::PendingVerification, 'email_verified_at' => null]);
            $this->actingAs($staff)->postJson($this->confirmationPath($staff, now()->addMinute()))->assertForbidden();
            $this->assertSame(AccountStatus::PendingVerification, $staff->fresh()->status);
        }
    }

    public function test_legacy_confirmed_pending_account_can_resend_and_activate(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $user = User::factory()->creator()->create(['status' => AccountStatus::PendingVerification, 'email_verified_at' => now()->subDay()]);
        $this->actingAs($user)->postJson('/api/v1/email/verification-notification')->assertNoContent();
        Notification::assertSentTo($user, MarketplaceVerifyEmail::class);
        $this->postJson($this->confirmationPath($user, now()->addMinute()))->assertNoContent();
        $this->assertSame(AccountStatus::Active, $user->fresh()->status);
        $this->assertTrue($user->email_verified_at->equalTo($user->fresh()->email_verified_at));
    }

    public function test_activated_editor_still_needs_professional_approval_and_category(): void
    {
        $editor = User::factory()->editor()->create(['status' => AccountStatus::PendingVerification, 'email_verified_at' => null]);
        $creator = User::factory()->creator()->create();
        $type = $this->catalogItem('content_types', 'First category');
        $other = $this->catalogItem('content_types', 'Second category');
        $editor->contentTypes()->attach($type);
        $job = WorkItem::factory()->open()->for($creator, 'creator')->create(['content_type_id' => $type, 'deadline' => now()->addDay()]);
        $listing = EditorService::factory()->for($editor, 'editor')->create(['content_type_id' => $type]);
        $proposal = ['cover_message' => 'Test proposal', 'proposed_price' => '31.25', 'estimated_delivery_days' => 4];

        $this->actingAs($editor)->postJson($this->confirmationPath($editor, now()->addMinute()))->assertNoContent();
        $this->actingAs($editor->fresh())->getJson('/api/v1/me/profile')->assertOk();
        $this->getJson('/api/v1/verification-requests/status')->assertOk()->assertJsonPath('data.status', null);
        $this->postJson("/api/v1/jobs/{$job->id}/applications", $proposal)->assertForbidden();
        $this->postJson("/api/v1/services/{$listing->id}/publication")->assertForbidden();
        $this->patchJson('/api/v1/me/profile', ['verification_status' => 'approved'])->assertUnprocessable();

        $record = EditorVerificationRequest::factory()->for($editor, 'editor')->create(['status' => 'pending']);
        $this->postJson("/api/v1/staff/verification-requests/{$record->id}/decisions", ['decision' => 'approve'])->assertForbidden();
        $record->forceFill(['status' => 'approved', 'decided_at' => now()])->save(); // Legacy, unscoped approval.
        $this->postJson("/api/v1/services/{$listing->id}/publication")->assertForbidden();
        $criterion = $this->publishCriterion($type);
        $approved = EditorVerificationRequest::factory()->for($editor, 'editor')->create([
            'status' => 'approved', 'specialty_id' => $type, 'criteria_id' => $criterion, 'decided_at' => now(),
            'valid_until' => now()->addDay(),
        ]);
        $this->postJson("/api/v1/services/{$listing->id}/publication")->assertOk();
        $this->getJson('/api/v1/editors/'.$editor->id)->assertJsonPath('data.verified_specialties.0.id', $type);
        $this->patchJson('/api/v1/me/profile', ['content_type_ids' => [$type, $other]])->assertOk();
        $otherListing = EditorService::factory()->for($editor, 'editor')->create(['content_type_id' => $other]);
        $otherJob = WorkItem::factory()->open()->for($creator, 'creator')->create(['content_type_id' => $other, 'deadline' => now()->addDays(5)]);
        $this->postJson("/api/v1/jobs/{$otherJob->id}/applications", $proposal)->assertForbidden();
        $this->postJson("/api/v1/services/{$otherListing->id}/publication")->assertForbidden();
        $admin = User::factory()->admin()->create();
        $pending = EditorVerificationRequest::factory()->for($editor, 'editor')->create([
            'status' => 'pending', 'specialty_id' => $other, 'criteria_id' => $this->publishCriterion($other),
        ]);
        $decision = "/api/v1/staff/verification-center/{$pending->id}/decisions";
        $this->actingAs($admin)->postJson($decision, ['action' => 'claim', 'revision' => 0])->assertOk();
        $this->postJson($decision, ['action' => 'reject', 'revision' => 0, 'reason' => 'Synthetic criteria not met'])->assertOk()
            ->assertJsonPath('data.status', 'rejected');
        $this->actingAs($editor->fresh())->postJson("/api/v1/jobs/{$otherJob->id}/applications", $proposal)->assertForbidden();
        $this->postJson("/api/v1/jobs/{$job->id}/applications", $proposal)->assertCreated();
        $this->travel(2)->days();
        $this->getJson('/api/v1/services')->assertJsonCount(0, 'data');
        $this->travelBack();
        $approved->forceFill(['reviewed_by_user_id' => $admin->id])->save();
        $review = "/api/v1/staff/verification-center/{$approved->id}/decisions";
        $this->actingAs($admin)->postJson($review, ['action' => 'revoke', 'revision' => 0, 'reason' => 'Synthetic revocation'])->assertOk()->assertJsonPath('data.status', 'revoked');
        $this->actingAs($editor->fresh())->getJson('/api/v1/services')->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/jobs/{$job->id}/applications", $proposal)->assertForbidden();
    }

    private function publishCriterion(string $category): string
    {
        $id = (string) Str::uuid();
        DB::table('verification_criteria')->insert([
            'id' => $id, 'specialty_id' => $category, 'version' => 'synthetic-1', 'synthetic' => true,
            'requirements' => json_encode(['fields' => ['display_name'], 'evidence' => [
                ['key' => 'sample', 'label' => 'Synthetic sample', 'required' => true],
            ]], JSON_THROW_ON_ERROR),
            'validity_days' => 10, 'published_at' => now(),
        ]);
        return $id;
    }

    private function confirmationPath(User $user, \DateTimeInterface $expiration, ?string $email = null): string
    {
        return URL::temporarySignedRoute('marketplace.email.confirm', $expiration, [
            'id' => $user->id, 'hash' => sha1($email ?? $user->email),
        ], absolute: false);
    }

    public function test_password_recovery_uses_a_single_use_token_and_requires_transport_to_send(): void
    {
        Notification::fake();
        $user = User::factory()->create(['role' => UserRole::Creator, 'status' => AccountStatus::PendingVerification]);
        config(['mail.default' => 'log']);
        $this->postJson('/api/v1/account-recovery', ['email' => $user->email])->assertServiceUnavailable();
        Notification::assertNothingSent();

        config(['mail.default' => 'smtp']);
        $this->postJson('/api/v1/account-recovery', ['email' => $user->email])->assertNoContent();
        Notification::assertSentTo($user, MarketplaceResetPassword::class);

        $password = 'unit-test-new-password';
        $input = ['email' => $user->email, 'token' => Password::createToken($user), 'password' => $password, 'password_confirmation' => $password];
        $this->postJson('/api/v1/account-recovery/confirm', $input)->assertNoContent();
        $this->assertTrue(Hash::check($password, $user->fresh()->password_hash));
        $this->postJson('/api/v1/account-recovery/confirm', $input)->assertUnprocessable();
    }
}
