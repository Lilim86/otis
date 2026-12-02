<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UsuarioResource extends JsonResource
{
    /**
     * A qué está vinculado el usuario (obs. 60): Personal (técnico, cobrador u otro empleado),
     * Persona (la persona cobradora de los edificios) o Empresa (el cliente del portal).
     *
     * @return list<array{tipo:string, nombre:string}>
     */
    private function vinculos(): array
    {
        $personal = $this->personal_id ? $this->personal : null;
        $persona = $this->persona_id ? $this->persona : null;
        $empresa = $this->empresa_id ? $this->empresa : null;

        return array_values(array_filter([
            $personal ? ['tipo' => 'Personal', 'nombre' => trim("{$personal->nombres} {$personal->apellidos}").($personal->cargo ? " ({$personal->cargo->nombre})" : '')] : null,
            $persona ? ['tipo' => 'Persona', 'nombre' => $persona->nombre_completo] : null,
            $empresa ? ['tipo' => 'Empresa', 'nombre' => $empresa->denominacion] : null,
        ]));
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'empresa_id' => $this->empresa_id,
            'personal_id' => $this->personal_id,
            'persona_id' => $this->persona_id,
            'roles' => $this->roles->pluck('name'),
            'vinculado_a' => $this->vinculos(),
            'estado' => (bool) $this->estado,
            'creado_por' => $this->creado_por,
            'actualizado_por' => $this->actualizado_por,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
