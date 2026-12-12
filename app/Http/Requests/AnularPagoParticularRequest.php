<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AnularPagoParticularRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'numero_recibo' => ['required', 'string', 'regex:/\APP-[0-7][0-9A-HJKMNP-TV-Z]{25}\z/'],
            'motivo_anulacion' => ['required', 'string', 'encoding:UTF-8', 'max:1000'],
            'confirmacion' => ['required', 'accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'numero_recibo.*' => 'Ingrese un número de recibo válido.',
            'motivo_anulacion.*' => 'Ingrese un motivo de anulación de hasta 1000 caracteres.',
            'confirmacion.*' => 'Confirme expresamente la anulación.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['_token', ...array_keys($this->rules())]) !== []) {
                $validator->errors()->add('solicitud', 'La solicitud contiene campos no permitidos.');
            }
        }];
    }
}
