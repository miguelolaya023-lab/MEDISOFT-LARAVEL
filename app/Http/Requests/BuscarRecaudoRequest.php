<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator as ContractValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Validator;

class BuscarRecaudoRequest extends FormRequest
{
    public function rules(): array
    {
        return ['numero_comprobante' => ['bail', 'required', 'string', 'size:29', 'regex:/\ACM-[0-7][0-9A-HJKMNP-TV-Z]{25}\z/']];
    }

    public function messages(): array
    {
        return ['numero_comprobante.*' => 'Ingrese un número de comprobante de cuota moderadora completo y válido.'];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['_token', ...array_keys($this->rules())]) !== []) {
                $validator->errors()->add('solicitud', 'La solicitud contiene campos no admitidos.');
            }
        }];
    }

    protected function failedValidation(ContractValidator $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }

        throw new HttpResponseException(response()->view('recaudos.buscar', [
            'anulacion' => $this->routeIs('recaudos.anulaciones.*'), 'errores' => $validator->errors()->all(),
        ], 422));
    }
}
