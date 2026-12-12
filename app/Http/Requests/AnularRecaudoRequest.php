<?php

namespace App\Http\Requests;

class AnularRecaudoRequest extends BuscarRecaudoRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'motivo_anulacion' => ['required', 'string', 'encoding:UTF-8', 'max:500'],
            'confirmacion' => ['required', 'accepted'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'motivo_anulacion.*' => 'Ingrese el motivo de anulación, de hasta 500 caracteres.',
            'confirmacion.*' => 'Confirme la anulación del recaudo.',
        ];
    }
}
