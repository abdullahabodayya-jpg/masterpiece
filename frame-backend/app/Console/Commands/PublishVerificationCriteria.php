<?php

namespace App\Console\Commands;

use App\Models\ContentType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use JsonException;

final class PublishVerificationCriteria extends Command
{
    protected $signature = 'verification:publish-criteria {file? : Path to an approved or synthetic JSON configuration}
                            {--local-demo : Publish the repeatable synthetic demonstration criteria on a local database}';

    protected $description = 'Publish an immutable criteria version and add named skill catalog entries';

    public function handle(): int
    {
        if ($this->option('local-demo')) {
            return $this->localDemo();
        }
        $file = $this->argument('file');
        if (! is_string($file) || ! is_file($file) || ! is_readable($file)) {
            $this->error('The configuration file cannot be read.');
            return self::FAILURE;
        }
        try {
            $config = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->error('The configuration must contain valid JSON.');
            return self::FAILURE;
        }
        if (! is_array($config)) {
            $this->error('The configuration must be an object.');
            return self::FAILURE;
        }

        $validator = Validator::make($config, [
            'specialty_id' => ['required', 'uuid', Rule::exists('content_types', 'id')->whereNull('deleted_at')],
            'version' => ['required', 'string', 'max:60'],
            'synthetic' => ['required', 'boolean'],
            'validity_days' => ['nullable', 'integer', 'between:1,65535'],
            'fields' => ['present', 'array', 'list'],
            'fields.*' => ['distinct', Rule::in(['display_name', 'professional_title', 'bio', 'experience_level', 'years_of_experience', 'work_history', 'skills', 'tools', 'availability', 'preferences', 'portfolio_ids', 'external_url'])],
            'evidence' => ['present', 'array', 'list', 'max:12'],
            'evidence.*' => ['required', 'array:key,label,required'],
            'evidence.*.key' => ['required', 'distinct', 'regex:/^[a-z0-9_-]{1,80}$/D'],
            'evidence.*.label' => ['required', 'string', 'max:240'],
            'evidence.*.required' => ['required', 'boolean'],
            'skills' => ['sometimes', 'array', 'list', 'max:200'],
            'skills.*' => ['required', 'string', 'distinct:ignore_case', 'max:120'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }
        $data = $validator->validated();
        if ($data['synthetic'] ? ! app()->environment('local', 'testing') : ! config('verification.real_evidence')) {
            $this->error('This environment is not configured for these criteria.');
            return self::FAILURE;
        }

        $published = DB::transaction(function () use ($data) {
            ContentType::lockForUpdate()->findOrFail($data['specialty_id']);
            if (DB::table('verification_criteria')->where('specialty_id', $data['specialty_id'])->where('version', $data['version'])->exists()) {
                return false;
            }
            foreach ($data['skills'] ?? [] as $skill) {
                DB::table('verification_skills')->insertOrIgnore(['id' => (string) Str::uuid(), 'name' => $skill]);
            }
            DB::table('verification_criteria')->insert([
                'id' => (string) Str::uuid(), 'specialty_id' => $data['specialty_id'], 'version' => $data['version'],
                'synthetic' => $data['synthetic'], 'validity_days' => $data['validity_days'] ?? null, 'published_at' => now(),
                'requirements' => json_encode(['fields' => $data['fields'], 'evidence' => $data['evidence']], JSON_THROW_ON_ERROR),
            ]);
            return true;
        });
        if (! $published) {
            $this->error('This specialty version already exists. Choose a new version.');
            return self::FAILURE;
        }
        $this->info('Specialty criteria published.');
        return self::SUCCESS;
    }

    private function localDemo(): int
    {
        $connection = DB::connection();
        if (! app()->environment('local') || ! in_array($connection->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || config('verification.real_evidence') || $this->argument('file')) {
            $this->error('Demo criteria require a loopback local environment with real evidence disabled and no configuration file.');
            return self::FAILURE;
        }

        $specialty = DB::transaction(function () {
            $category = ContentType::orderBy('id')->lockForUpdate()->first();
            if (! $category) {
                return null;
            }
            $version = 'synthetic-local-demo-v1';
            $published = DB::table('verification_criteria')->where('version', $version)->where('synthetic', true)->first();
            if ($published) {
                return ContentType::withTrashed()->find($published->specialty_id)?->name;
            }
            DB::table('verification_skills')->insertOrIgnore(['id' => (string) Str::uuid(), 'name' => 'Synthetic demo editing skill']);
            DB::table('verification_criteria')->insert([
                'id' => (string) Str::uuid(), 'specialty_id' => $category->id, 'version' => $version,
                'synthetic' => true, 'published_at' => now(),
                'requirements' => json_encode([
                    'fields' => ['display_name', 'professional_title'],
                    'evidence' => [['key' => 'synthetic-sample', 'label' => 'Synthetic work sample only', 'required' => true]],
                ], JSON_THROW_ON_ERROR),
            ]);
            return $category->name;
        });
        if ($specialty === null) {
            $this->error('A catalog specialty is required to publish demonstration criteria.');
            return self::FAILURE;
        }
        $this->info("Synthetic demo criteria available for $specialty.");
        return self::SUCCESS;
    }
}
