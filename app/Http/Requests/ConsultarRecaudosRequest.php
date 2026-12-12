<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator as ContractValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ConsultarRecaudosRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'fecha_inicial' => ['bail', 'required_with:fecha_final', 'nullable', 'date_format:Y-m-d'],
            'fecha_final' => ['bail', 'required_with:fecha_inicial', 'nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_inicial'],
            'eps_id' => ['bail', 'nullable', 'integer', 'min:1', 'exists:eps,id'],
            'estado' => ['nullable', 'string', Rule::in(['REGISTRADO', 'ANULADO'])],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:2147483647'],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha_inicial.*' => 'Ingrese una fecha inicial válida junto con la fecha final.',
            'fecha_final.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
            'fecha_final.*' => 'Ingrese una fecha final válida junto con la fecha inicial.',
            'eps_id.*' => 'Seleccione una EPS existente.',
            'estado.*' => 'Seleccione un estado permitido.',
            'page.*' => 'Seleccione una página válida.',
        ];
    }

    public function validationData(): array
    {
        return $this->query();
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff(array_keys($this->query()), array_keys($this->rules())) !== []) {
                $validator->errors()->add('filtros', 'La consulta contiene filtros no admitidos.');
            }
        }];
    }

    protected function failedValidation(ContractValidator $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }

        throw new HttpResponseException(response()->view('recaudos.consulta', [
            'filtros' => [], 'errores' => $validator->errors()->all(), 'recaudos' => null, 'entidades' => [], 'total' => null,
        ], 422));
    }
}
