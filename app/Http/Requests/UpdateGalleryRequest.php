<?php

namespace App\Http\Requests;

use App\Models\Photo;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateGalleryRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('gallery'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'cover_photo_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists(Photo::class, 'id')->where('gallery_id', $this->route('gallery')->id),
            ],
        ];
    }
}
