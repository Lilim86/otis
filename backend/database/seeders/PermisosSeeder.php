<?php

namespace Database\Seeders;

use App\Http\Middleware\VerificaPermiso;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermisosSeeder extends Seeder
{
    /**
     * Módulos obsoletos (Fase 1): ascensores -> equipos, repuestos -> insumos, mantenimientos -> visitas.
     * Solo el Administrador conserva la consulta del histórico; ningún otro rol los recibe.
     */
    public const OBSOLETOS = ['ascensores', 'mantenimientos', 'repuestos'];

    /** Fase 7 (obs. 42–43): el antiguo rol «Técnico» se divide en dos. */
    public const TECNICO_SUPERVISOR = 'Técnico supervisor';

    public const TECNICO_CAMPO = 'Técnico de campo';

    /** Crea un permiso por cada operación de cada módulo (leídos de las rutas) y el rol Administrador con todos. */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $nombres = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($ruta) => in_array('permiso', $ruta->gatherMiddleware(), true))
            ->flatMap(fn ($ruta) => collect($ruta->methods())->reject(fn ($m) => $m === 'HEAD')->map(
                fn ($metodo) => VerificaPermiso::permisoDe(Request::create('/'.$ruta->uri(), $metodo))
            ))->push('seguridad.administrar', 'portal.usar')->unique()->sort()->values();

        foreach ($nombres as $nombre) {
            Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
        }

        // Módulos obsoletos: sus rutas de escritura ya no existen, así que se borran esos permisos (queda solo .ver).
        Permission::where(fn ($q) => collect(self::OBSOLETOS)->each(fn ($m) => $q->orWhere('name', 'like', "{$m}.%")))
            ->where('name', 'not like', '%.ver')->delete();

        $admin = Role::firstOrCreate(['name' => 'Administrador', 'guard_name' => 'web']);
        $admin->syncPermissions(Permission::all());

        $this->separarTecnicos();
        $this->rolesBase();

        User::where('username', 'admin')->first()?->assignRole($admin);
    }

    /** Perfiles por área del menú de SOFIA: cada uno puede operar sus módulos y solo consultar el resto. */
    private function rolesBase(): void
    {
        $areas = [
            'Planificación' => ['paises', 'departamentos', 'provincias', 'municipios', 'zonas', 'vias-acceso'],
            // Comercial ya no opera cobranzas (obs. 59): solo las consulta, como todo lo demás.
            'Comercial' => ['empresas', 'edificios', 'contratos', 'cuotas-contrato', 'personas', 'pedidos-catalogo', 'productos-catalogo'],
            'Almacenes' => ['almacenes', 'insumos', 'grupos-bienes', 'movimientos-almacen', 'compras', 'facturas-proveedor'],
            'Financiero' => ['bancos', 'cuentas-bancarias', 'comprobantes', 'pagos-clientes', 'ingresos-tesoreria', 'traspasos-cuentas', 'ordenes-cancelacion', 'fondos-rendir', 'rendiciones-fondo', 'cobranzas'],
            'Recursos Humanos' => ['cargos', 'profesiones', 'personal', 'planillas', 'asistencias', 'ausencias', 'contratos-tecnicos'],
        ];

        $consulta = Permission::where('name', 'like', '%.ver')->where('name', 'not like', 'seguridad.%')
            ->where('name', 'not like', 'usuarios.%')->where('name', 'not like', 'citas.%')
            ->where(fn ($q) => collect(self::OBSOLETOS)->each(fn ($m) => $q->where('name', 'not like', "{$m}.%")))->pluck('name');

        foreach ($areas as $nombre => $modulos) {
            $propios = Permission::where(fn ($q) => collect($modulos)->each(fn ($m) => $q->orWhere('name', 'like', "{$m}.%")))->pluck('name');
            Role::firstOrCreate(['name' => $nombre, 'guard_name' => 'web'])->syncPermissions($propios->merge($consulta)->unique());
        }

        // Técnico supervisor (obs. 43): opera el área técnica (incluido asignar emergencias) y consulta almacenes y lo
        // que necesita para programar (edificios, clientes, contratos, ubicaciones). Nunca Financiero ni RRHH.
        $tecnicos = ['ingenieria', 'visitas-mantenimiento', 'clasificadores-tecnicos', 'equipos', 'ordenes-mantenimiento', 'emergencias'];
        $lectura = ['almacenes', 'insumos', 'grupos-bienes', 'movimientos-almacen', 'edificios', 'empresas', 'contratos',
            'paises', 'departamentos', 'provincias', 'municipios', 'zonas', 'vias-acceso'];
        Role::firstOrCreate(['name' => self::TECNICO_SUPERVISOR, 'guard_name' => 'web'])->syncPermissions(
            Permission::where(fn ($q) => collect($tecnicos)->each(fn ($m) => $q->orWhere('name', 'like', "{$m}.%")))->pluck('name')
                ->merge(Permission::whereIn('name', collect($lectura)->map(fn ($m) => "{$m}.ver"))->pluck('name'))->unique()
        );

        // Roles que no existen en el menú de SOFIA pero sí en la empresa: solo reciben lo que necesitan.
        $explicitos = [
            // Técnico de campo (obs. 42): Mi ruta (por su cargo), sus visitas y emergencias (la API filtra las suyas)
            // y los equipos en lectura. No asigna, no edita y no ve Comercial, Financiero ni RRHH.
            self::TECNICO_CAMPO => ['visitas-mantenimiento.ver', 'emergencias.ver', 'equipos.ver'],
            // Va a los edificios a cobrar mantenimientos y renovaciones de contrato.
            'Cobrador' => [
                'cobranzas.ver', 'cobranzas.crear', 'cobranzas.editar',
                'contratos.ver', 'cuotas-contrato.ver', 'edificios.ver', 'empresas.ver', 'personas.ver',
                'ordenes-mantenimiento.ver', 'cuentas-bancarias.ver', 'bancos.ver', 'visitas-mantenimiento.ver',
            ],
            // Agenda del gerente general, registro de visitas, consultas y llamadas de emergencia.
            'Secretaría' => [
                'citas.ver', 'citas.crear', 'citas.editar', 'citas.eliminar', 'citas.restaurar',
                'pedidos-catalogo.ver', 'pedidos-catalogo.editar',
                'personas.ver', 'personas.crear', 'personas.editar',
                'empresas.ver', 'edificios.ver', 'contratos.ver', 'personal.ver',
                // Recibe la llamada, confirma o corrige la criticidad y despacha al técnico desde la bandeja.
                'emergencias.ver', 'emergencias.crear', 'emergencias.editar', 'emergencias.asignar',
                'equipos.ver', 'insumos.ver', 'ordenes-mantenimiento.ver',
                // Coordina con el técnico: ve el cronograma de visitas.
                'visitas-mantenimiento.ver',
            ],
        ];
        // Cliente: solo entra a su portal. No ve ningún módulo interno.
        $explicitos += ['Cliente' => ['portal.usar']];
        foreach ($explicitos as $nombre => $permisos) {
            Role::firstOrCreate(['name' => $nombre, 'guard_name' => 'web'])
                ->syncPermissions(Permission::whereIn('name', $permisos)->pluck('name'));
        }

        Role::firstOrCreate(['name' => 'Consulta', 'guard_name' => 'web'])->syncPermissions($consulta);

        // Gerencia (obs. 59): consulta todo, la ingeniería y los reportes (que salen de lo que puede ver)
        // y recibe los avisos de las citas que agenda Secretaría (citas.ver + CitaController::exigirGerente).
        Role::firstOrCreate(['name' => 'Gerencia', 'guard_name' => 'web'])
            ->syncPermissions($consulta->merge(Permission::where('name', 'like', 'ingenieria.%')->orWhere('name', 'citas.ver')->pluck('name'))->unique());
    }

    /**
     * Una sola vez: el rol «Técnico» pasa a llamarse «Técnico supervisor» (conserva a sus usuarios) y los que son
     * técnicos de campo por su cargo pasan a «Técnico de campo». Si el rol nuevo ya existe, no se toca nada.
     */
    private function separarTecnicos(): void
    {
        $viejo = Role::where('name', 'Técnico')->where('guard_name', 'web')->first();
        if (! $viejo || Role::where('name', self::TECNICO_SUPERVISOR)->exists()) {
            return;
        }
        $viejo->update(['name' => self::TECNICO_SUPERVISOR]);
        $campo = Role::firstOrCreate(['name' => self::TECNICO_CAMPO, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        User::role(self::TECNICO_SUPERVISOR)->with('personal.cargo')->get()
            ->filter(fn (User $u) => $u->esTecnico() && ! str_contains(mb_strtoupper((string) $u->personal?->cargo?->nombre), 'SUPERVISOR'))
            ->each(fn (User $u) => $u->syncRoles([$campo]));
    }
}
