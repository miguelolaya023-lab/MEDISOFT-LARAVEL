<?php

namespace App\Http\Requests;

use App\Models\Rol;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateRolRequest extends FormRequest
{
    public function authorize(): bool
    {
        $rol = $this->route('rol');

        return $rol instanceof Rol && $this->user()->can('update', $rol);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Rol $rol */
        $rol = $this->route('rol');

        return [
            'nombre' => ['required', 'string', 'max:100', Rule::unique('roles', 'nombre')->ignore($rol->getKey())],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'permisos' => ['nullable', 'array'],
            'permisos.*' => ['integer', 'distinct', 'exists:permisos,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del rol es obligatorio.',
            'nombre.max' => 'El nombre del rol no puede superar los 100 caracteres.',
            'nombre.unique' => 'Ya existe un rol con ese nombre.',
            'descripcion.max' => 'La descripción no puede superar los 255 caracteres.',
            'permisos.array' => 'La selección de permisos no es válida.',
            'permisos.*.integer' => 'Cada permiso seleccionado debe ser válido.',
            'permisos.*.distinct' => 'No se deben enviar permisos repetidos.',
            'permisos.*.exists' => 'Alguno de los permisos seleccionados no pertenece al catálogo funcional.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('nombre')) {
                    return;
                }

                /** @var Rol $rol */
                $rol = $this->route('rol');
                $nombre = (string) $this->input('nombre', '');
                if ($nombre === '') {
                    return;
                }

                $duplicado = Rol::query()
                    ->where('id', '!=', $rol->getKey())
                    ->whereRaw('LOWER(nombre) = ?', [Str::lower($nombre)])
                    ->exists();

                if ($duplicado) {
                    $validator->errors()->add('nombre', 'Ya existe un rol con ese nombre.');
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $descripcion = trim((string) $this->input('descripcion', ''));

        $this->merge([
            'nombre' => trim((string) $this->input('nombre', '')),
            'descripcion' => $descripcion !== '' ? $descripcion : null,
        ]);
    }
}
