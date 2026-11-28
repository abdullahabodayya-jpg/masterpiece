<?php

namespace Database\Seeders;

use App\Models\ContentType;
use App\Models\EditingTool;
use App\Services\Payments\CommissionCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Seeder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

final class FrameDemoSeeder extends Seeder
{
    private const DATABASE = 'frame_admin_demo';

    private const ADMIN_EMAIL = 'admin@frame-demo.example.test';

    // A short, original VP8 preview shared by the synthetic submissions.
    private const SAMPLE_VIDEO = 'GkXfo59ChoEBQveBAULygQRC84EIQoKEd2VibUKHgQRChYECGFOAZwEAAAAAAANeEU2bdLlNu4tTq4QVSalmU6yBbk27i1OrhBZUrmtTrIGT'
        .'TbuLU6uEH0O2dVOsgdRNu4xTq4QcU7trU6yCA0zsrgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAVSalm'
        .'oCrXsYMPQkBEiYREC5I9TYCGQ2hyb21lV0GGQ2hyb21lFlSua7yuuteBAXPFh2Ukz5hWZoSDgQFV7oEBhoVWX1ZQOOCdsIFguoFAU8CBAVWw'
        .'kFWxgQFVuYECVbqBDVW7gQEfQ7Z1AQAAAAAAAmzngQCgQQGhQMyBAAAAEAcAnQEqYABAAAqHCIWFiJmEiDgCADphb7SLyPflUKTR//KcQu1p'
        .'Z2nFwXLwGQHYiW/G0wh2vK3u9hizOHbpszgc/ujNYDfhAkuTnP1Ap1cgAt/Hz1vhQBb9i9SYajRB4Y7FCSEwL352nyoao/8ap/I858zkcoE3'
        .'PeRiQ5Q5ny5gIKqD5SdtWDAaHBT/3/UNXQCkARDYwkOIL2APb4Z+DkVuhRiZToJHFqLi7tMmfv4pIg+oZIHsEi6LY2t27ToTkzF+RhvbkAB1'
        .'oa+mre6BAaWoUAMAnQEqYABAAAqHCIWFiJmEiDgCAAZMJ86dOnTp06dOnTfA/uuuAKDiocGBAI4AEQMAKhHAAB7NAA3/HHqgAprfN8Rysa9J'
        .'nHgA/ujGuNaAOCuMal0CbRmKMN16zdiKlNiidume1OS682WoAHWhmaaX7oEBpZLRAQAqEcAAGAAYWC/0AAiFKAD7gQCg3qG9gQEeABEDACwR'
        .'wAAYAB5HB/QAA9uGaYSw7q5xOwhmAP7ox7WRFUK7N/a+hoSH4gsk3j/WTt0zY53uh4VWAHWhmaaX7oEBpZLRAQAqEcAAGAAYWC/0AAiFKAD7'
        .'gY6g1qG0gQGlAPECACwRwAAYAB09//QAAj+nWaftx6trtFWA/ujKIUilUiLP0CIsx2//jVkBol0cAHWhmaaX7oEBpZLRAQAqEcAAGAAYWC/0'
        .'AAiFKAD7ggEeoMehpYECLgDxAgAsEcAAGAAbRwf0AAECR9M+9bLqcsBAAP7oxeNIlWB1oZmml+6BAaWS0QEAKhHAABgAGFgv9AAIhSgA+4IB'
        .'pRxTu2uNu4uzgQC3hveBAfGB1A==';

    private const THEMES = [
        ['Amman café tour', 'Cut a warm, fast-paced tour of three independent cafés in Jabal Amman.', 'Keep the café ambience under the voiceover.'],
        ['A weekend in Ajloun', 'Turn a day of trail and forest footage into a practical weekend guide.', 'Keep the trail map legible on a phone.'],
        ['Dead Sea travel diary', 'Edit the arrival, shoreline walk, and sunset into a short travel diary.', 'Hold the wide shot through the end of the narration.'],
        ['Ramadan recipes from Salt', 'Build chapter cards and captions for a home-cooking episode.', 'Match the Arabic captions to the spoken recipe.'],
        ['Aqaba reef cleanup', 'Tell the story of a volunteer morning using shoreline and interview footage.', 'Open with the volunteers preparing their equipment.'],
        ['سوق الجمعة في عمّان', 'مونتاج جولة قصيرة في السوق مع الحفاظ على أصوات المكان.', 'خلّي صوت البائع واضح، وخفّف الموسيقى شوي.'],
        ['Wadi Rum night skies', 'Build a calm sequence around timelapses, camp audio, and a short interview.', 'Keep the night sky grading consistent across the cuts.'],
        ['Petra before sunrise', 'Assemble a short field guide from the approach and the first light at Petra.', 'Add the opening-hours card after the title.'],
        ['قسم الإنتاج في إربد', 'تحرير لقاء مع فريق طلابي وإضافة عناوين عربية واضحة.', 'استخدم اللقطة الواسعة قبل سؤال الجمهور.'],
        ['Jordanian design conversations', 'Cut a designer interview with project inserts and speaker titles.', 'Use the updated credit card from the shared brief.'],
    ];

    private Connection $db;

    private FilesystemAdapter $disk;

    private CarbonImmutable $now;

    private array $newFiles = [];

    public function run(CommissionCalculator $commission): void
    {
        $this->db = DB::connection();
        $pdo = $this->guard();
        $lock = 'frame_demo_seed:'.self::DATABASE;
        $statement = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $statement->execute([$lock]);
        if ((int) $statement->fetchColumn() !== 1) {
            throw new RuntimeException('Another Frame demo seed is already running.');
        }

        try {
            $marker = $this->db->table('users')->where('id', $this->id('admin'))->first(['email']);
            if ($marker !== null) {
                if ($marker->email !== self::ADMIN_EMAIL) {
                    throw new RuntimeException('The Frame demo admin identifier is already in use.');
                }
                $this->command?->info('Frame demo data is already installed.');

                return;
            }

            $password = getenv('FRAME_DEMO_ADMIN_PASSWORD');
            if ($password === false || strlen($password) < 16 || strlen($password) > 72) {
                throw new RuntimeException('Set FRAME_DEMO_ADMIN_PASSWORD to a private demo password of 16–72 bytes.');
            }

            $this->disk = Storage::disk('local');
            $this->now = CarbonImmutable::now();
            $this->newFiles = [];
            try {
                // A committed demo admin is the marker for the whole graph, including its private files.
                $this->db->transaction(fn () => $this->seed($password, $commission));
            } catch (Throwable $exception) {
                try {
                    if ($this->db->table('users')->where('id', $this->id('admin'))->doesntExist()) {
                        foreach ($this->newFiles as $path) {
                            if (! $this->disk->delete($path)) {
                                report(new RuntimeException('Could not remove a private Frame demo file after rollback.'));
                            }
                        }
                    }
                } catch (Throwable $cleanup) {
                    report($cleanup);
                }
                throw $exception;
            }

            $this->command?->info('Frame demo data installed.');
        } finally {
            $statement = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([$lock]);
        }
    }

    private function guard(): PDO
    {
        if (! app()->environment('local') || config('frame.payment_mode') !== 'disabled'
            || ! in_array($this->db->getDriverName(), ['mysql', 'mariadb'], true)
            || $this->db->getDatabaseName() !== self::DATABASE
            || ! in_array($this->db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)) {
            throw new RuntimeException('FrameDemoSeeder requires local mode, disabled payments, and the local frame_admin_demo database.');
        }

        $write = $this->db->getPdo();
        $read = $this->db->getReadPdo();
        if ($write !== $read || $write->query('SELECT DATABASE()')->fetchColumn() !== self::DATABASE) {
            throw new RuntimeException('FrameDemoSeeder requires one local PDO connection to frame_admin_demo.');
        }

        return $write;
    }

    private function seed(string $password, CommissionCalculator $commission): void
    {
        $this->call([ContentTypeSeeder::class, EditingToolSeeder::class]);
        $catalog = ContentType::query()->orderBy('name')->pluck('id', 'name');
        $tool = EditingTool::query()->orderBy('name')->value('id');
        if ($catalog->isEmpty()) {
            throw new RuntimeException('Frame demo requires at least one active content type.');
        }
        $types = array_map(fn (string $name) => $catalog->get($name) ?? $catalog->first(), [
            'Short-form Videos', 'YouTube Videos', 'Vlogs', 'Educational Videos', 'Documentaries',
            'Short-form Videos', 'Cinematic Videos', 'Vlogs', 'Event Highlights', 'Interviews',
        ]);

        $this->put('users', 'admin', [
            'name' => 'Frame Demo Admin', 'email' => self::ADMIN_EMAIL,
            'role' => 'admin', 'status' => 'active', 'password_hash' => Hash::make($password),
            'email_verified_at' => $this->registration(0, 1), 'created_at' => $this->registration(0, 1),
        ]);
        $this->accounts('creator', 30);
        $this->accounts('editor', 20);
        $this->verification($types);

        $projects = $this->marketplace($types, $tool);
        foreach ($projects as $index => $project) {
            $this->project($index, $project, $commission);
        }
        $this->community();
        $this->conversations($projects);
    }

    private function accounts(string $role, int $count): void
    {
        $first = ['Rana', 'Yousef', 'Lina', 'Omar', 'Farah', 'Kareem', 'Hala', 'Sami', 'Dana', 'Laith',
            'Nour', 'Tariq', 'Reem', 'Zaid', 'Maya', 'Ahmad', 'سلمى', 'يزن', 'رند', 'حمزة'];
        $studio = $role === 'creator'
            ? ['Olive Lantern', 'Amman Field Notes', 'Sidr Stories', 'Balqa Table', 'Aqaba Atlas', 'حكايات السرو']
            : ['Cedar Cut', 'Saffron Edit', 'North Frame', 'Salt Color Lab', 'Olive Assembly', 'مونتاج البلد'];
        $cities = ['Amman', 'Irbid', 'Salt', 'Aqaba', 'Madaba', 'Jerash'];
        $niches = ['Food and culture', 'Travel', 'Education', 'Local businesses', 'Interviews', 'Community stories'];

        for ($i = 0; $i < $count; $i++) {
            $created = $this->registration($i, $count);
            $city = $cities[$i % count($cities)];
            $name = $first[$i % count($first)].' · '.$studio[$i % count($studio)];
            $status = match (true) {
                $role === 'creator' && $i === 27 => 'suspended',
                $role === 'creator' && $i === 28 => 'restricted',
                $role === 'creator' && $i === 29, $role === 'editor' && $i >= 10 && $i < 16 => 'pending_verification',
                default => 'active',
            };

            $profile = $role === 'creator' ? [
                'creator_niche' => $niches[$i % count($niches)],
                'audience_size' => 350 + 271 * $i, 'audience_size_updated_at' => $created,
            ] : [
                'professional_title' => ['Short-form video editor', 'Documentary editor', 'Motion graphics editor'][$i % 3],
                'experience_level' => ['intermediate', 'senior', 'expert', 'junior'][$i % 4],
                'years_of_experience' => [3, 6, 9, 1][$i % 4], 'is_open_to_work' => $i < 10,
            ];

            $this->put('users', "$role:$i", $profile + [
                'name' => $name, 'display_name' => $name,
                'email' => sprintf('%s%02d@frame-demo.example.test', $role, $i + 1),
                'bio' => $role === 'creator' ? "Independent creator documenting everyday stories in $city."
                    : "Jordan-based video editor working from $city on English and Arabic footage.",
                'role' => $role, 'status' => $status, 'password_hash' => Hash::make(Str::random(48)),
                'email_verified_at' => $status === 'pending_verification' ? null : $created, 'created_at' => $created,
            ]);
        }
    }

    private function verification(array $types): void
    {
        for ($i = 0; $i < 15; $i++) {
            $submitted = $this->now->subDays($i < 10 ? 60 - $i : 10 + $i);
            $status = $i < 10 ? 'approved' : ($i < 13 ? 'pending' : 'rejected');
            $key = "verification:$i";
            $path = 'editor-verification/'.$this->id($key).'.pdf';
            $this->file($path, $this->evidence());

            $this->put('editor_verification_requests', $key, [
                'editor_id' => $this->id("editor:$i"), 'status' => $status,
                'document_type' => 'professional_evidence', 'document_file_name' => 'frame-demo-portfolio.pdf',
                'document_storage_key' => $path, 'submitted_at' => $submitted, 'created_at' => $submitted,
                'reviewed_by_user_id' => $status === 'pending' ? null : $this->id('admin'),
                'decided_at' => $status === 'pending' ? null : $submitted->addDay(),
                'decision_notes' => match ($status) {
                    'approved' => 'Synthetic portfolio demonstrates editing, captions, and audio mixing.',
                    'rejected' => 'Please include a credited editing sample with your next submission.',
                    default => null,
                },
            ]);

            if ($status === 'approved') {
                foreach (array_unique($types) as $type) {
                    $this->db->table('user_content_types')->insert([
                        'user_id' => $this->id("editor:$i"), 'content_type_id' => $type, 'created_at' => $submitted,
                    ]);
                }
            }
        }
    }

    private function marketplace(array $types, ?string $tool): array
    {
        $offers = [];
        for ($i = 0; $i < 25; $i++) {
            [$title, $brief] = self::THEMES[$i % 10];
            $package = ['Social cut', 'Story edit', 'Captioned cut'][intdiv($i, 10)];
            $offer = [
                'editor_id' => $this->id('editor:'.($i % 10)),
                'content_type_id' => $types[$i % count($types)],
                'title' => "$package · $title", 'description' => $brief,
                'price' => $this->price($i), 'currency' => 'USD',
                'delivery_days' => 4 + $i % 6, 'status' => $i < 15 ? 'active' : ($i < 21 ? 'paused' : 'draft'),
                'created_at' => $this->now->subDays(42),
            ];
            $offers[] = $offer + ['id' => $this->put('editor_services', "service:$i", $offer)];
        }

        $projects = [];
        for ($i = 0; $i < 40; $i++) {
            [$title, $brief] = self::THEMES[$i % 10];
            $format = ['launch edit', 'trailer', 'vertical cut', 'extended edit'][intdiv($i, 10)];
            $created = $this->now->subDays(12 + $i % 12);
            $work = [
                'creator_id' => $this->id('creator:'.($i % 20)),
                'type' => 'job', 'title' => "$title · $format", 'description' => $brief,
                'content_type_id' => $types[$i % count($types)], 'editing_tool_id' => $tool,
                'budget_min' => $this->price($i), 'budget_max' => $this->price($i + 4), 'currency' => 'USD',
                'deadline' => $i < 10 ? $created->addDays(10) : $this->now->addDays(4 + $i % 10),
                'status' => $i < 31 ? 'open' : ($i < 36 ? 'paused' : 'draft'), 'created_at' => $created,
            ];

            if ($i < 18) {
                $work = $this->activate($work, $this->id('editor:'.($i % 10)), $this->price($i + 1), $i);
            }
            $work['id'] = $this->put('work_items', "job:$i", $work);
            $this->applications($i, $work);

            if ($i < 18) {
                $projects[] = $work;
            }
        }

        for ($i = 0; $i < 15; $i++) {
            $offer = $offers[$i];
            $created = $this->now->subDays(12 + $i);
            $work = [
                'creator_id' => $this->id('creator:'.($i + 5)),
                'editor_id' => $offer['editor_id'], 'editor_service_id' => $offer['id'],
                'type' => 'service_request', 'title' => $offer['title'],
                'description' => $offer['description'].' Please include a captioned export.',
                'content_type_id' => $offer['content_type_id'], 'quantity' => 1, 'currency' => $offer['currency'],
                'budget_min' => $offer['price'], 'budget_max' => $offer['price'],
                'deadline' => $this->now->addDays(6 + $i % 7),
                'status' => match (true) {
                    $i === 12 => 'closed', $i === 13 => 'cancelled', $i === 14 => 'pending_agreement', default => 'open',
                },
                'agreed_price' => $i === 14 ? $offer['price'] : null, 'created_at' => $created,
            ];

            if ($i < 7) {
                $work = $this->activate($work, $offer['editor_id'], $offer['price'], 18 + $i);
            }
            $work['id'] = $this->put('work_items', "request:$i", $work);
            if ($i < 7) {
                $projects[] = $work;
            }
        }

        return $projects;
    }

    private function activate(array $work, string $editor, string $price, int $index): array
    {
        $created = $work['created_at'];
        $status = $index < 10 ? 'completed' : ($index < 18 ? 'in_review' : 'in_progress');

        return array_replace($work, [
            'editor_id' => $editor, 'agreed_price' => $price,
            'agreed_at' => $created->addDay(), 'started_at' => $created->addDays(2),
            'completed_at' => $status === 'completed' ? $created->addDays(7) : null, 'status' => $status,
            'updated_at' => $created->addDays($status === 'completed' ? 7 : 3),
        ]);
    }

    private function applications(int $job, array $work): void
    {
        $pitches = [
            'I can send a first cut with royalty-free scratch audio and an Arabic caption pass.',
            'I would start with the interview selects and share a pacing sample before the full edit.',
            'بقدر أجهّز نسخة أولى للمراجعة، مع ترجمة واضحة ونسخة مناسبة للموبايل.',
        ];
        $total = $job < 28 ? 3 : ($job < 36 ? 2 : 0);
        for ($i = 0; $i < $total; $i++) {
            $this->put('job_applications', "application:$job:$i", [
                'work_item_id' => $work['id'], 'editor_id' => $this->id('editor:'.(($job + $i) % 10)),
                'cover_message' => $pitches[$i], 'proposed_price' => $this->price($job + $i + 1),
                'estimated_delivery_days' => $i + 4,
                'status' => $job < 18 && $i === 0 ? 'accepted' : ['pending', 'shortlisted', 'withdrawn'][$i],
                'created_at' => $work['created_at']->addHours(4 + $i),
            ]);
        }
    }

    private function project(int $i, array $work, CommissionCalculator $commission): void
    {
        $started = $work['started_at'];
        $quote = $commission->quote($work['agreed_price']);
        $paymentKey = "payment:$i";
        $payment = $this->put('payments', $paymentKey, $quote + [
            'work_item_id' => $work['id'], 'creator_id' => $work['creator_id'], 'currency' => 'USD',
            // This namespaced, synthetic identifier has the local academic shape only.
            'provider_name' => 'stripe_sandbox', 'provider_payment_id' => 'cs_test_FRAMEDEMO'.str_replace('-', '', $this->id($paymentKey)),
            'status' => 'succeeded', 'created_at' => $started->subHours(12), 'paid_at' => $started->subHours(6),
        ]);

        for ($sequence = 1; $sequence <= ($i < 15 ? 2 : 1); $sequence++) {
            $key = "delivery:$i:$sequence";
            $status = match (true) {
                $i < 10 => 'accepted',
                $sequence === 2, $i >= 23 => 'pending',
                $work['status'] === 'in_review' => 'in_review',
                default => 'submitted',
            };
            $submitted = $status !== 'pending' ? $started->addDays($sequence) : null;
            $reviewed = in_array($status, ['accepted', 'in_review'], true) ? $submitted->addHours(9) : null;
            $path = $submitted ? 'work-deliverables/'.$this->id($key).'.webm' : null;
            if ($path) {
                $this->file($path, base64_decode(self::SAMPLE_VIDEO, true));
            }
            $this->put('deliverables', $key, [
                'work_item_id' => $work['id'], 'sequence_number' => $sequence,
                'title' => $sequence === 1 ? 'Main edit' : 'Captioned vertical cut',
                'description' => 'Demo export for timeline, audio balance, and caption review.',
                'status' => $status, 'due_at' => $status === 'pending' ? $this->now->addDays($sequence + 1) : $started->addDays(3 + $sequence),
                'file_name' => $path ? 'frame-demo-preview.webm' : null, 'storage_key' => $path,
                'submitted_at' => $submitted, 'reviewed_at' => $reviewed,
                'review_notes' => $reviewed ? ($status === 'accepted' ? 'Approved for the presentation cut.' : 'Checking the titles on a phone.') : null,
                'created_at' => $started, 'updated_at' => $reviewed ?? $submitted ?? $started,
            ]);
        }

        if ($work['completed_at']) {
            $completed = $work['completed_at'];
            $this->put('payouts', "payout:$i", [
                'work_item_id' => $work['id'], 'payment_id' => $payment, 'editor_id' => $work['editor_id'],
                'currency' => 'USD', 'amount' => $quote['editor_net_amount'],
                'status' => $i % 2 === 0 ? 'paid' : 'pending',
                'created_at' => $completed, 'paid_at' => $i % 2 === 0 ? $completed->addDay() : null,
            ]);
            foreach (['creator', 'editor'] as $direction) {
                $other = $direction === 'creator' ? 'editor' : 'creator';
                $this->put('reviews', "review:$i:$direction", [
                    'work_item_id' => $work['id'],
                    'reviewer_user_id' => $work[$direction.'_id'], 'reviewed_user_id' => $work[$other.'_id'],
                    'rating' => $i % 3 === 0 ? 4 : 5,
                    'comment' => $direction === 'creator'
                        ? ['The editor kept the local voices clear and delivered the captions on time.', 'التسليم كان مرتب والتعديلات وصلت بسرعة.'][$i % 2]
                        : ['The brief and timecoded notes made revisions straightforward.', 'ملاحظات واضحة وتواصل سريع طوال المشروع.'][$i % 2],
                    'created_at' => $completed->addHours(12),
                ]);
            }
        }

        if ($i >= 20) {
            $this->put('refunds', "refund:$i", [
                'payment_id' => $payment, 'requested_by_user_id' => $work['creator_id'],
                'currency' => 'USD', 'amount' => $quote['amount'],
                'status' => $i >= 23 ? 'pending' : 'cancelled',
                'reason' => $i >= 23 ? 'The release was postponed and the creator requested a full demo refund.'
                    : 'The original release date moved. Can we refund the current booking while we revise the plan?',
                'created_at' => $i >= 23 ? $this->now->subHours($i - 22) : $this->now->subDays(2),
            ]);
        }
    }

    private function community(): void
    {
        $comments = [
            'The natural sound makes this feel like being there. Which mic did you use?',
            'حبيت ترتيب اللقطات. ممكن تشاركنا كيف اخترت الموسيقى؟',
            'The Arabic captions read really well on mobile. Thanks for sharing the workflow!',
        ];

        for ($i = 0; $i < 50; $i++) {
            [$topic, , $note] = self::THEMES[$i % 10];
            $created = $this->now->subDays(2 + $i % 10)->addHours($i % 5);
            $body = match (intdiv($i, 10)) {
                0 => "Location notes for $topic. We recorded thirty seconds of room sound at each stop.",
                1 => "ملاحظات من التصوير: $topic. جرّبنا نسخة قصيرة للموبايل ونسخة أطول مع ترجمة.",
                2 => "Editing question for $topic. $note Would you open with the interview or the location?",
                3 => "Behind the scenes on $topic. The small crew shared a single shot list and a backup audio recorder.",
                default => "Production diary for $topic. Saving these notes for the next cut.",
            };
            $visibility = $i < 42 ? 'public' : ($i < 46 ? 'connections_only' : 'private');
            $post = $this->put('posts', "post:$i", [
                'author_id' => $this->actor($i), 'body' => $body,
                'visibility' => $visibility, 'status' => $i === 41 ? 'archived' : 'published', 'created_at' => $created,
            ]);
            if ($i >= 40) {
                continue;
            }

            for ($j = 0; $j < 4; $j++) {
                $this->reaction("post:$i:$j", $post, null, $i + $j + 1, $created->addHours($j + 1));
            }
            foreach ($comments as $j => $body) {
                $commentTime = $created->addHours($j + 5);
                $comment = $this->put('comments', "comment:$i:$j", [
                    'post_id' => $post, 'author_id' => $this->actor($i + $j + 4),
                    'body' => $body, 'status' => 'published', 'created_at' => $commentTime,
                ]);
                if ($i * 3 + $j < 90) {
                    $this->reaction("comment:$i:$j", null, $comment, $i + $j + 7, $commentTime->addHour());
                }
            }
        }

        for ($i = 0; $i < 50; $i++) {
            $created = $this->now->subDays(9 + $i % 3);
            $status = $i < 32 ? 'accepted' : ($i < 44 ? 'pending' : ($i < 48 ? 'rejected' : 'cancelled'));
            $this->put('connections', "connection:$i", [
                'requester_id' => $this->id('creator:'.($i % 25)),
                'recipient_id' => $this->id('editor:'.(($i + 3 * intdiv($i, 25)) % 10)),
                'status' => $status, 'created_at' => $created,
                'responded_at' => $status !== 'pending' ? $created->addDay() : null,
            ]);
        }
    }

    private function reaction(string $key, ?string $post, ?string $comment, int $actor, CarbonImmutable $created): void
    {
        $this->put('reactions', "reaction:$key", [
            'user_id' => $this->actor($actor), 'post_id' => $post, 'comment_id' => $comment,
            'reaction_type' => ['like', 'love', 'celebrate', 'insightful'][$actor % 4], 'created_at' => $created,
        ]);
    }

    private function conversations(array $projects): void
    {
        foreach ($projects as $i => $work) {
            $topic = $work['title'];
            [, , $note] = self::THEMES[$i < 18 ? $i % 10 : $i - 18];
            $this->conversation("project:$i", $topic, $work['creator_id'], $work['editor_id'], $work['id'],
                $work['started_at']->addHour(), [
                    "I've uploaded the shot list for $topic. Please flag anything missing before the first pass.",
                    'I have the references. I’ll send the opening sequence first so we can agree on pacing.',
                    $note,
                    'تمام، براجع الملاحظات وببعت النسخة الأولى مع الترجمة.',
                ]);
        }

        for ($i = 0; $i < 5; $i++) {
            [$topic] = self::THEMES[$i];
            $this->conversation("direct:$i", "Planning · $topic", $this->id("creator:$i"), $this->id("editor:$i"), null,
                $this->now->subDays(4 + $i % 2), [
                    "Hi! I’m putting together a short piece about $topic. Do you have time to discuss a cut next week?",
                    'Yes. Send me the footage length and the format you need. Would you like Arabic captions?',
                    'Yes please, with a vertical export for social. The first cut can use scratch audio.',
                    'ممتاز، خلّينا نرتّب موعد قصير ونراجع اللقطات والمدة المطلوبة.',
                ]);
        }
    }

    private function conversation(string $key, string $title, string $creator, string $editor, ?string $work, CarbonImmutable $created, array $messages): void
    {
        $last = $created->addMinutes(15 * (count($messages) - 1));
        $conversation = $this->put('conversations', "conversation:$key", [
            'created_by_user_id' => $creator, 'work_item_id' => $work,
            'title' => $title, 'created_at' => $created, 'updated_at' => $last,
        ]);
        foreach ([$creator, $editor] as $i => $user) {
            $this->db->table('conversation_participants')->insert([
                'conversation_id' => $conversation, 'user_id' => $user, 'joined_at' => $created,
                'last_read_at' => $i === 0 ? $last->subMinutes(15) : $last, 'created_at' => $created,
            ]);
        }
        foreach ($messages as $i => $message) {
            $this->put('conversation_body', "message:$key:$i", [
                'conversation_id' => $conversation, 'sender_id' => $i % 2 === 0 ? $creator : $editor,
                'message_body' => $message, 'created_at' => $created->addMinutes(15 * $i),
            ]);
        }
    }

    private function actor(int $index): string
    {
        $index %= 35;

        return $this->id($index < 25 ? "creator:$index" : 'editor:'.($index - 25));
    }

    private function price(int $index): string
    {
        return (75 + $index * 6).'.00';
    }

    private function registration(int $index, int $count): CarbonImmutable
    {
        $date = $this->now->startOfMonth()->subMonths(5 - intdiv($index * 6, $count))->addHours($index + 1);

        return $date->min($this->now);
    }

    private function id(string $key): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "https://frame-demo.example.test/v1/$key")->toString();
    }

    private function put(string $table, string $key, array $values): string
    {
        $id = $this->id($key);
        $this->db->table($table)->insert(['id' => $id] + $values);

        return $id;
    }

    private function file(string $path, string $contents): void
    {
        if ($this->disk->exists($path)) {
            if ($this->disk->get($path) !== $contents) {
                throw new RuntimeException('A generated private demo file path is already occupied.');
            }

            return;
        }

        $this->newFiles[] = $path;
        if (! $this->disk->put($path, $contents, ['visibility' => 'private'])) {
            throw new RuntimeException('Could not write a private Frame demo file.');
        }
    }

    private function evidence(): string
    {
        $text = 'BT /F1 22 Tf 72 740 Td (FRAME - Synthetic portfolio evidence) Tj '
            .'0 -38 Td /F1 12 Tf (Academic demo file. Contains no personal information.) Tj '
            .'0 -22 Td (Sample competencies: editing, captioning and audio mixing.) Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($text)." >>\nstream\n".$text."\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = "0000000000 65535 f \n";
        foreach ($objects as $i => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($i + 1)." 0 obj\n".$object."\nendobj\n";
        }

        return $pdf."xref\n0 6\n".$offsets."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
