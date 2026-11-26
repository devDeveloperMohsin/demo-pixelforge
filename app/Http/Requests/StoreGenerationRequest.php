<?php

namespace App\Http\Requests;

use App\Models\Generation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGenerationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $images = $this->input('reference_images');

        if (is_array($images)) {
            $this->merge([
                'reference_images' => array_values(array_filter(
                    array_map(fn ($url) => is_string($url) ? trim($url) : $url, $images),
                    fn ($url) => $url !== null && $url !== '',
                )),
            ]);
        }
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', Rule::in(Generation::SIZES)],
            'quality' => ['required', Rule::in(Generation::QUALITIES)],
            'reference_images' => ['nullable', 'array', 'max:'.Generation::MAX_REFERENCE_IMAGES],
            'reference_images.*' => ['string', 'url:http,https', 'max:2048', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference_images.max' => 'You can add at most '.Generation::MAX_REFERENCE_IMAGES.' reference images.',
            'reference_images.*.url' => 'Each reference image must be a valid http(s) URL.',
            'reference_images.*.distinct' => 'Reference image URLs must be different.',
        ];
    }
}
