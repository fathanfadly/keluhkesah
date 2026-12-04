<?php

namespace App\Http\Requests;

use App\Models\Business;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBusinessRequest extends FormRequest
{
    public function authorize(): bool
    {
        $business = $this->route('business');

        return $this->user() !== null && $business && $this->user()->can('update', $business);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $business = $this->route('business');

        return [
            'name' => ['required', 'string', 'max:150'],
            'slug' => [
                'nullable',
                'string',
                'max:120',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('businesses', 'slug')->ignore($business?->id),
            ],
            'category' => ['required', 'string', Rule::in(Business::CATEGORIES)],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:30'],
            'google_place_id' => ['nullable', 'string', 'max:255', 'required_without:google_review_url'],
            'google_review_url' => ['nullable', 'url:http,https', 'max:1000', 'required_without:google_place_id'],
            'welcome_message' => ['nullable', 'string', 'max:500'],
            'brand_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'redirect_mode' => ['required', Rule::in(['landing', 'direct'])],
            'is_active' => ['boolean'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'remove_logo' => ['boolean'],
            'background' => ['nullable', 'image', 'max:4096'],
            'remove_background' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama usaha wajib diisi.',
            'slug.regex' => 'Slug URL hanya boleh berisi huruf kecil, angka, dan tanda hubung (-).',
            'slug.unique' => 'Slug URL ini sudah dipakai usaha lain.',
            'google_place_id.required_without' => 'Isi Google Place ID atau Link Google Review minimal salah satu.',
            'google_review_url.required_without' => 'Isi Link Google Review atau Google Place ID minimal salah satu.',
            'google_review_url.url' => 'Format link Google Review harus berupa URL valid (diawali https://).',
            'logo.image' => 'File logo harus berupa gambar (PNG, JPG, WebP).',
            'logo.max' => 'Ukuran logo maksimal 2MB.',
            'background.image' => 'File background harus berupa gambar (PNG, JPG, WebP).',
            'background.max' => 'Ukuran gambar background maksimal 4MB.',
        ];
    }
}
