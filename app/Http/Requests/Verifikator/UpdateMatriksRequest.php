<?php

namespace App\Http\Requests\Verifikator;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateMatriksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->hasRole('verifikator');
    }

    public function rules(): array
    {
        return [
            'tingkatan_id' => ['sometimes', 'integer', 'exists:tingkatan_lomba,id'],
            'tahapan_id' => ['sometimes', 'integer', 'exists:tahapan_lomba,id'],
            'tingkatan' => ['sometimes', 'string', 'max:200'],
            'tahapan' => ['sometimes', 'string', 'max:100'],
            'min_sks' => ['nullable', 'integer', 'min:0'],
            'max_sks' => ['nullable', 'integer', 'min:0'],
            'sks' => ['nullable', 'string', 'max:20'],
            'nilai' => ['nullable', 'string', 'max:10'],
            'huruf_nilai' => ['nullable', 'string', 'max:10'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $minSks = $this->input('min_sks');
                $maxSks = $this->input('max_sks');

                if (!is_null($minSks) && !is_null($maxSks) && (int) $maxSks < (int) $minSks) {
                    $validator->errors()->add('max_sks', 'Nilai max_sks harus lebih besar atau sama dengan min_sks.');
                }
            },
        ];
    }
}
