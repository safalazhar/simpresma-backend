<?php

namespace App\Http\Requests\Verifikator;

use Illuminate\Foundation\Http\FormRequest;

class ApprovePengajuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->hasRole('verifikator');
    }

    public function rules(): array
    {
        return [
            'bidang_id' => ['nullable', 'integer', 'exists:bidang_lomba,id'],
            'bidang' => ['nullable', 'string', 'max:100'],
            'feedback_verifikator' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
