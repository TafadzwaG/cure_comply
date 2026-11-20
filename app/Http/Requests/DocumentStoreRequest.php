<?php

namespace App\Http\Requests;

use App\Enums\DocumentCategory;
use App\Enums\DocumentStatus;
use App\Models\Document;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DocumentStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', Document::class);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:4000'],
            'category' => ['required', Rule::enum(DocumentCategory::class)],
            'status' => ['required', Rule::enum(DocumentStatus::class)],
            'source_type' => ['required', Rule::in(Document::sourceTypes())],
            'publisher' => ['nullable', 'string', 'max:255'],
            'published_on' => ['nullable', 'date'],
            'is_featured' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'external_url' => [
                Rule::requiredIf(fn () => $this->input('source_type') === Document::SOURCE_LINK),
                'nullable',
                'url',
                'max:2048',
                'starts_with:http://,https://',
            ],
            'file' => [
                Rule::requiredIf(fn () => $this->input('source_type') === Document::SOURCE_FILE),
                'nullable',
                'file',
                'max:20480',
                'mimes:pdf,doc,docx,xls,xlsx,csv',
                'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,text/plain',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Upload the document file, or switch the source to an external link.',
            'file.mimetypes' => 'The file content does not match an allowed type. Only PDF, Word, Excel, and CSV files are accepted.',
            'external_url.required' => 'Provide the link this document points to, or switch the source to a file upload.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_featured' => $this->boolean('is_featured'),
            'sort_order' => $this->filled('sort_order') ? (int) $this->input('sort_order') : 0,
        ]);
    }
}
