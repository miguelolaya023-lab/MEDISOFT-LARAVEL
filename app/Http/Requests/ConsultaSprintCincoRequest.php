<?php

namespace App\Http\Requests;

use App\Models\TramiteCobroEps;
use Illuminate\Contracts\Validation\Validator as ContractValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ConsultaSprintCincoRequest extends FormRequest
{
    public const ESTADOS = ['PENDIENTE', 'RADICADO', 'ACEPTADO', 'RECHAZADO', 'CERRADO'];

    protected function prepareForValidation(): void
    {
        foreach (['numero_radicado', 'numero_tramite'] as $campo) {
            if (is_string($this->query($campo))) {
                $this->query->set($campo, TramiteCobroEps::normalizarNumero($this->query($campo)));
            }
        }
    }

    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        $eps = ['eps_id' => ['bail', 'nullable', 'integer', 'min:1', 'exists:eps,id']];
        if ($this->routeIs('tramites-eps.consulta')) {
            if (! $this->query()) {
                return [];
            }

            return $eps + [
                'numero_tramite' => ['nullable', 'required_without:numero_radicado', 'prohibits:numero_radicado', 'string', 'regex:/\ATRM-[0-9A-HJKMNP-TV-Z]{26}\z/'],
                'numero_radicado' => ['nullable', 'required_without:numero_tramite', 'string', 'max:100', TramiteCobroEps::FORMATO_RADICADO],
            ];
        }
        $informe = $this->routeIs('informes.*');
        $exportar = $this->routeIs('informes.*.exportar');
        $obligatorio = $informe && ($exportar || $this->query());
        $reglas = [
            'fecha_inicial' => ['bail', $obligatorio ? 'required' : 'required_with:fecha_final', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before:9999-12-31'],
            'fecha_final' => ['bail', $obligatorio ? 'required' : 'required_with:fecha_inicial', 'nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_inicial', 'before:9999-12-31'],
        ];
        if (! $exportar) {
            $reglas['page'] = ['sometimes', 'required', 'integer', 'min:1', 'max:2147483647'];
        }

        return $reglas + match ($this->route('tipo')) {
            'atenciones' => ['tipo_paciente' => ['nullable', 'string', Rule::in(['PARTICULAR', 'EPS'])]],
            'tramites' => $eps + ['estado' => ['nullable', 'string', Rule::in(self::ESTADOS)]],
            'recaudos', 'remisiones' => $eps,
            'auditoria' => [
                'usuario' => ['bail', 'nullable', 'string', ...($this->query('usuario') === 'SISTEMA' ? [] : ['integer', 'min:1', 'exists:users,id'])],
                'accion' => ['bail', 'nullable', 'string', 'max:50', 'exists:auditorias,accion'],
                'entidad' => ['bail', 'nullable', 'string', 'max:100', 'exists:auditorias,entidad'],
            ],
            default => [],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff(array_keys($this->query()), array_keys($this->rules()))) {
                $validator->errors()->add('filtros', 'La consulta contiene filtros no admitidos.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'fecha_inicial.*' => 'Indique el inicio del período con una fecha válida.',
            'fecha_final.*' => 'Indique una fecha final válida, igual o posterior a la inicial.',
            'numero_radicado.*' => 'Indique un número de trámite o un radicado válido.',
            'numero_tramite.*' => 'Indique solo un trámite válido o un radicado.',
            '*.*' => 'El filtro :attribute no es válido.',
        ];
    }

    protected function failedValidation(ContractValidator $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }
        $ruta = $this->routeIs('informes.*') ? 'informes.'.$this->route('tipo') : $this->route()->getName();
        throw new HttpResponseException(response()->view('informes.error', ['errores' => $validator->errors()->all(), 'ruta' => $ruta], 422));
    }
}
