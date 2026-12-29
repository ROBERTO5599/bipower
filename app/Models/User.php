<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'nombre',
        'primer_apellido',
        'segundo_apellido',
        'nick_name',
        'password',
        'sucursal_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    // Esto le dice a Laravel que el "username" es nick_name
    public function getAuthIdentifierName()
    {
        return 'nick_name';
    }

    // Nombre completo accesible como $user->nombre_completo
    public function getNombreCompletoAttribute()
    {
        return "{$this->nombre} {$this->primer_apellido} {$this->segundo_apellido}";
    }

    public function username()
    {
        return 'nick_name';
    }

    // Relación con sucursal
    public function sucursal()
    {
        return $this->belongsTo(Sucursal::class, 'sucursal_id');
    }

    /**
     * Roles asignados al usuario en la intranet (tabla user_role).
     */
    public function roles()
    {
        return $this->belongsToMany(Role::class, 'user_role', 'user_id', 'role_id');
    }

    /**
     * Roles de módulos de Power BI asignados al usuario (tabla roles_user_powerbi).
     */
    public function rolesPowerBi()
    {
        return $this->belongsToMany(RolePowerBi::class, 'roles_user_powerbi', 'user_id', 'role_powerbi_id')
            ->withTimestamps();
    }

    /**
     * Sucursales específicamente asignadas al usuario para Power BI (tabla sucursales_user_powerbi).
     * Usado por perfiles Líder PowerBi, Auditor PowerBi o personalizados.
     */
    public function sucursalesPowerBi()
    {
        return $this->belongsToMany(Sucursal::class, 'sucursales_user_powerbi', 'user_id', 'sucursal_id')
            ->withTimestamps();
    }

    /**
     * Obtiene los id_valora_mas asignados explícitamente en sucursales_user_powerbi.
     */
    protected function getCustomPowerBiSucursalIds(): array
    {
        static $hasPivotTable = null;
        if ($hasPivotTable === null) {
            try {
                $hasPivotTable = \Illuminate\Support\Facades\Schema::hasTable('sucursales_user_powerbi');
            } catch (\Throwable $e) {
                $hasPivotTable = false;
            }
        }

        if (!$hasPivotTable) {
            return [];
        }

        if ($this->relationLoaded('sucursalesPowerBi')) {
            return $this->sucursalesPowerBi
                ->whereNotNull('id_valora_mas')
                ->pluck('id_valora_mas')
                ->unique()
                ->values()
                ->toArray();
        }

        return $this->sucursalesPowerBi()
            ->whereNotNull('sucursals.id_valora_mas')
            ->pluck('sucursals.id_valora_mas')
            ->unique()
            ->values()
            ->toArray();
    }

    /**
     * Verifica si el usuario tiene permiso para un módulo de Power BI específico.
     * Los Super Administradores (rol 77 o PBI Super Administrador) tienen acceso total.
     */
    public function hasPowerBiRole($roleId)
    {
        $roleType = $this->getPbiRoleType();

        // 1. Super Administrador (77 o is_admin): Acceso total
        if ($roleType === 'super_admin') {
            return true;
        }

        // 2. Inicio (Rol 1):
        //    - Regional/Gerente sin módulos personalizados: acceso automático a Inicio.
        //    - Líder/Auditor/modulo_user: solo si tiene asignado explícitamente el Rol 1 en roles_user_powerbi
        //      (o si no tiene ningún módulo asignado aún, para evitar bucle de redirección).
        if ((int) $roleId === 1 && !is_null($roleType)) {
            $hasCustomModules = $this->relationLoaded('rolesPowerBi')
                ? $this->rolesPowerBi->isNotEmpty()
                : $this->rolesPowerBi()->exists();

            if (!$hasCustomModules) {
                return true;
            }
        }

        // 2.1 Crédito Externo (Atrato) (Rol 21): Acceso por permiso 84 o 85
        if ((int) $roleId === 21 && ($this->hasPermission(84) || $this->hasPermission(85))) {
            return true;
        }

        // 2.2 Tarjetas de Lealtad (Rol 22): Acceso por permiso 30 o 31
        if ((int) $roleId === 22 && ($this->hasPermission(30) || $this->hasPermission(31))) {
            return true;
        }

        // 3. Módulos asignados en roles_user_powerbi (1 al 22)
        if ($this->relationLoaded('rolesPowerBi')) {
            return $this->rolesPowerBi->contains('id', $roleId);
        }

        return $this->rolesPowerBi()->where('roles_powerbi.id', $roleId)->exists();
    }

    /**
     * Verifica acceso explícito al módulo piloto MySonda (Rol Power BI #23 en roles_user_powerbi).
     */
    public function hasMysondaAccess(): bool
    {
        if ($this->relationLoaded('rolesPowerBi')) {
            return $this->rolesPowerBi->contains('id', 23);
        }

        return $this->rolesPowerBi()->where('roles_powerbi.id', 23)->exists();
    }

    /**
     * Retorna la URL de la primera pantalla autorizada para el usuario.
     */
    public function getFirstAuthorizedPowerBiRoute(): string
    {
        if ($this->hasPowerBiRole(1)) {
            return route('home');
        }

        $map = [
            1 => 'home',
            2 => 'resumen-ejecutivo.index',
            3 => 'operaciones-cartera.index',
            4 => 'ventas.index',
            5 => 'inventario-piso.index',
            6 => 'inventario-apartados.index',
            7 => 'inventario-rematado.index',
            8 => 'clientes.index',
            9 => 'creditos.index',
            10 => 'certificados.index',
            11 => 'gastos-finanzas.index',
            12 => 'bancos.index',
            13 => 'reporte-pagos-tarjeta.index',
            14 => 'control-caja-arqueos.index',
            15 => 'colaboradores.index',
            16 => 'bonos-comisiones.index',
            17 => 'metas-forecast.index',
            18 => 'tablero-control.index',
            19 => 'graficas.index',
            20 => 'caminado.index',
            21 => 'credito-externo.index',
            22 => 'tarjetas-lealtad.index',
        ];

        $userRoleIds = $this->rolesPowerBi()->pluck('roles_powerbi.id')->toArray();
        foreach ($map as $roleId => $routeName) {
            if (in_array($roleId, $userRoleIds)) {
                return route($routeName);
            }
        }

        return route('home');
    }

    /**
     * Sucursales asignadas a este usuario como Gerente Regional.
     */
    public function sucursalesRegionales()
    {
        return $this->hasMany(Sucursal::class, 'regional_user_id');
    }

    /**
     * Verificar si el usuario tiene un permiso / rol específico por ID.
     */
    public function hasPermission($permissionId)
    {
        $userRoles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->get();
        return $userRoles->pluck('id')->contains($permissionId);
    }

    /**
     * Verificar si el usuario tiene un rol específico.
     */
    public function hasRole($roleName)
    {
        return $this->roles->pluck('nombre')->contains($roleName);
    }

    /**
     * Determinar el tipo de rol de Power BI para el usuario.
     * @return string|null 'super_admin' | 'regional' | 'gerente' | 'lider' | 'auditor' | 'modulo_user' | null
     */
    public function getPbiRoleType()
    {
        $userRoles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->get();
        $roleNames = $userRoles->pluck('nombre')->map(fn($n) => mb_strtolower(trim((string) $n)))->toArray();

        if (
            $this->is_admin ||
            in_array('pbi super administrador', $roleNames) ||
            in_array('super administrador', $roleNames) ||
            in_array('super administrador powerbi', $roleNames) ||
            $userRoles->contains('id', 77)
        ) {
            return 'super_admin';
        }

        if (
            in_array('pbi regional', $roleNames) ||
            in_array('regional', $roleNames) ||
            in_array('regional powerbi', $roleNames) ||
            $userRoles->contains('id', 78)
        ) {
            return 'regional';
        }

        if (
            in_array('pbi gerente', $roleNames) ||
            in_array('gerente', $roleNames) ||
            in_array('gerente powerbi', $roleNames) ||
            $userRoles->contains('id', 79)
        ) {
            return 'gerente';
        }

        if (
            in_array('líder powerbi', $roleNames) ||
            in_array('lider powerbi', $roleNames) ||
            in_array('pbi líder', $roleNames) ||
            in_array('pbi lider', $roleNames)
        ) {
            return 'lider';
        }

        if (
            in_array('auditor powerbi', $roleNames) ||
            in_array('pbi auditor', $roleNames)
        ) {
            return 'auditor';
        }

        // Si tiene asignado algún módulo en la tabla roles_user_powerbi
        $hasPbiRoles = $this->relationLoaded('rolesPowerBi')
            ? $this->rolesPowerBi->isNotEmpty()
            : $this->rolesPowerBi()->exists();

        if ($hasPbiRoles) {
            return 'modulo_user';
        }

        // Si no se le ha asignado ningún rol de Power BI, retorna null (sin acceso)
        return null;
    }

    /**
     * Obtener los id_valora_mas de las sucursales permitidas para Power BI según perfil:
     * - super_admin: todas las sucursales (opcionalmente filtradas por regional).
     * - regional: su zona asignada (sucursals.regional_user_id), o personalizadas si tiene en sucursales_user_powerbi.
     * - gerente: únicamente su sucursal asignada (users.sucursal_id).
     * - lider / auditor: estrictamente las sucursales seleccionadas en sucursales_user_powerbi.
     * - modulo_user: sucursales_user_powerbi si tiene asignadas; de lo contrario, su sucursal asignada.
     *
     * @param int|string|null $regionalUserIdFilter
     * @return array
     */
    public function getPbiPermittedSucursalIds($regionalUserIdFilter = null)
    {
        $roleType = $this->getPbiRoleType();

        if ($roleType === 'super_admin') {
            $query = Sucursal::whereNotNull('id_valora_mas');
            if (!empty($regionalUserIdFilter)) {
                $query->where('regional_user_id', $regionalUserIdFilter);
            }
            return $query->pluck('id_valora_mas')->toArray();
        }

        $customIds = $this->getCustomPowerBiSucursalIds();

        if ($roleType === 'regional') {
            if (!empty($customIds)) {
                return $customIds;
            }
            return $this->sucursalesRegionales()
                ->whereNotNull('id_valora_mas')
                ->pluck('id_valora_mas')
                ->toArray();
        }

        if ($roleType === 'gerente') {
            if ($this->sucursal && !is_null($this->sucursal->id_valora_mas)) {
                return [$this->sucursal->id_valora_mas];
            }
            return !empty($customIds) ? $customIds : [];
        }

        if ($roleType === 'lider' || $roleType === 'auditor') {
            return $customIds;
        }

        if ($roleType === 'modulo_user') {
            if (!empty($customIds)) {
                return $customIds;
            }
            if ($this->sucursal && !is_null($this->sucursal->id_valora_mas)) {
                return [$this->sucursal->id_valora_mas];
            }
            return [];
        }

        // Sin rol asignado: Arreglo vacío (acceso denegado / 0 sucursales)
        return [];
    }

    /**
     * Obtener la colección de modelos Sucursal permitidos para Power BI.
     * @param int|string|null $regionalUserIdFilter
     */
    public function getPbiPermittedSucursales($regionalUserIdFilter = null)
    {
        $ids = $this->getPbiPermittedSucursalIds($regionalUserIdFilter);
        if (empty($ids)) {
            return collect();
        }

        return Sucursal::whereIn('id_valora_mas', $ids)->get();
    }
}