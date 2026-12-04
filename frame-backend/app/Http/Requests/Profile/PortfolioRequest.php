<?php

namespace App\Http\Requests\Profile;

use App\Http\Requests\Marketplace\ModuleWriteRequest;
use Illuminate\Validation\Rule;

final class PortfolioRequest extends ModuleWriteRequest
{
    public function rules(): array
    {
        $updating = $this->isMethod('PATCH') || $this->route('portfolioId') !== null;
        $presence = $updating ? 'sometimes' : 'required';

        return [
            'title' => [$presence, 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'content_type_id' => [$presence, 'required', 'uuid', Rule::exists('content_types', 'id')->whereNull('deleted_at')],
            'external_url' => [Rule::requiredIf(! $updating && ! $this->hasFile('file')), 'nullable', 'string', 'max:512', 'url:http,https', 'prohibits:file'],
            'file' => ['sometimes', 'required', 'file', 'max:20480', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }
}
