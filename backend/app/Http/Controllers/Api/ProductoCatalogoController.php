<?php

namespace App\Http\Controllers\Api;

use App\Models\ProductoCatalogo;
use Illuminate\Database\Eloquent\Model;

/**
 * Productos del catálogo que el cliente ve en su portal (ascensores, escaleras, montacargas).
 * Revisión integral – Fase 5 (obs. 27): antes solo se cargaban con un seeder; ahora Comercial los administra.
 */
class ProductoCatalogoController extends CrudController
{
    protected string $modelo = ProductoCatalogo::class;

    protected array $buscar = ['codigo', 'nombre', 'categoria', 'descripcion'];

    protected array $filtros = ['categoria'];

    protected array $orden = [['orden', 'asc'], ['nombre', 'asc']];

    /** Un producto ya pedido por un cliente no se borra: se da de baja para que deje de salir en el catálogo. */
    protected array $dependientes = ['pedidos' => 'pedidos del catálogo'];

    protected function reglas(?Model $registro): array
    {
        return [
            'codigo' => ['required', 'string', 'max:30', $this->unico('productos_catalogo', 'codigo', $registro)],
            'categoria' => ['required', 'string', 'max:60'],
            'nombre' => ['required', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            // En la pantalla se escriben una por línea: «Capacidad: 8 personas».
            'especificaciones_texto' => ['nullable', 'string', 'max:3000'],
            'imagen_url' => ['nullable', 'url:https,http', 'max:500'],
            'catalogo_url' => ['nullable', 'url:https,http', 'max:500'],
            'orden' => ['nullable', 'integer', 'between:0,999'],
        ];
    }

    /** «Etiqueta: valor» por línea → [{etiqueta, valor}], el formato que muestra el portal. */
    protected function datosParaGuardar(array $datos): array
    {
        if (array_key_exists('especificaciones_texto', $datos)) {
            $datos['especificaciones'] = collect(preg_split('/\R/', (string) $datos['especificaciones_texto']))
                ->map(fn ($linea) => array_map('trim', explode(':', $linea, 2)))
                ->filter(fn ($p) => ($p[0] ?? '') !== '')
                ->map(fn ($p) => ['etiqueta' => $p[0], 'valor' => $p[1] ?? ''])->values()->all();
            unset($datos['especificaciones_texto']);
        }

        return $datos;
    }

    protected function valoresPorDefecto(): array
    {
        return ['orden' => 0];
    }
}
