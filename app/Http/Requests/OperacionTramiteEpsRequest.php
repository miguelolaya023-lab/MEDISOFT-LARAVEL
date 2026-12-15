<?php

namespace App\Http\Requests;

use App\Models\SoporteTramiteEps;
use App\Models\TramiteCobroEps;
use App\Services\ArchivosSoporteEps;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class OperacionTramiteEpsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->routeIs('tramites-eps.radicaciones.store') && is_string($this->input('numero_radicado'))) {
            $this->merge(['numero_radicado' => TramiteCobroEps::normalizarNumero($this->input('numero_radicado'))]);
        }
    }

    public function rules(): array
    {
        return ['confirmacion' => ['required', 'accepted']] + match ($this->route()->getName()) {
            'tramites-eps.soportes.store' => [
                'archivo' => ['required', 'file', 'max:'.(ArchivosSoporteEps::MAX_BYTES / 1024)],
                'tipo_soporte' => ['required', 'string', Rule::in(array_keys(SoporteTramiteEps::TIPOS))],
                'observacion' => ['nullable', 'string', 'max:300'],
            ],
            'tramites-eps.radicaciones.store' => [
                'numero_radicado' => ['required', 'string', 'max:100', TramiteCobroEps::FORMATO_RADICADO],
                'fecha_radicacion' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('America/Bogota')->toDateString()],
            ],
            'tramites-eps.estados.store' => [
                'estado_anterior' => ['required', 'string', Rule::in(['RADICADO', 'ACEPTADO', 'RECHAZADO'])],
                'nuevo_estado' => ['required', 'string', Rule::in(['ACEPTADO', 'RECHAZADO', 'CERRADO'])],
                'observacion' => ['required_if:nuevo_estado,RECHAZADO', 'nullable', 'string', 'max:1000'],
            ],
            default => [],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['_token', ...array_keys($this->rules())]) !== []) {
                $validator->errors()->add('solicitud', 'Se recibieron campos ajenos a esta operación.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'confirmacion.*' => 'Confirme la operación.',
            'archivo.*' => 'Seleccione un PDF, PNG o JPG válido de hasta 10 MiB.',
            'numero_radicado.*' => 'Indique el número del radicado, con letras, números o separadores válidos.',
            'fecha_radicacion.*' => 'Indique una fecha de radicación válida, hasta hoy.',
            'observacion.required_if' => 'Escriba el motivo del rechazo.',
            'observacion.max' => 'La observación excede la longitud admitida.',
            'tipo_soporte.*' => 'Seleccione el tipo de soporte.',
            'estado_anterior.*' => 'Revise el estado actual del trámite.',
            'nuevo_estado.*' => 'Seleccione un estado permitido.',
        ];
    }
}
