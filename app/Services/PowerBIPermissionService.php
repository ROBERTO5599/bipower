<?php

namespace App\Services;

use App\Models\User;
use App\Models\Sucursal;
use Illuminate\Support\Facades\Auth;

class PowerBIPermissionService
{
    /**
     * Get list of Regional Users for Super Admin filter dropdowns.
     * Returns users who are assigned as regional_user_id on at least one sucursal OR have role 'PBI Regional'.
     *
     * @return \Illuminate\Support\Collection
     */
    public static function getRegionales()
    {
        $assignedUserIds = Sucursal::whereNotNull('regional_user_id')
            ->pluck('regional_user_id')
            ->unique()
            ->filter()
            ->toArray();

        return User::whereIn('id', $assignedUserIds)
            ->orWhereHas('roles', function ($q) {
                $q->where('nombre', 'PBI Regional')->orWhere('roles.id', 78);
            })
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Get permitted sucursal IDs for a given user or current authenticated user.
     *
     * @param User|null $user
     * @param int|string|null $regionalUserIdFilter
     * @return array
     */
    public static function getPermittedSucursalIds(?User $user = null, $regionalUserIdFilter = null): array
    {
        $user = $user ?: Auth::user();
        if (!$user) {
            return [];
        }

        return $user->getPbiPermittedSucursalIds($regionalUserIdFilter);
    }

    /**
     * Get permitted Sucursal Eloquent models for dropdowns/views.
     *
     * @param User|null $user
     * @param int|string|null $regionalUserIdFilter
     * @return \Illuminate\Support\Collection
     */
    public static function getPermittedSucursales(?User $user = null, $regionalUserIdFilter = null)
    {
        $user = $user ?: Auth::user();
        if (!$user) {
            return collect();
        }

        return $user->getPbiPermittedSucursales($regionalUserIdFilter);
    }

    /**
     * Obtiene dinámicamente los id_valora_mas de las sucursales SVM (no MYSONDA)
     * que están activas y tienen su base de datos sistema_prendario_{id} en el servidor.
     *
     * @return array<int>
     */
    public static function getActiveSvmDbIds(): array
    {
        static $cachedIds = null;
        if ($cachedIds !== null) {
            return $cachedIds;
        }

        try {
            $schemas = \Illuminate\Support\Facades\DB::select(
                "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'sistema_prendario_%'"
            );
            $existingDbIds = [];
            foreach ($schemas as $row) {
                $suffix = str_replace('sistema_prendario_', '', (string) $row->SCHEMA_NAME);
                if (ctype_digit($suffix)) {
                    $existingDbIds[(int) $suffix] = true;
                }
            }

            $svmIds = Sucursal::whereNotNull('id_valora_mas')
                ->where('activo', 1)
                ->whereRaw("UPPER(TRIM(COALESCE(descripcion, ''))) != 'MYSONDA'")
                ->whereRaw("UPPER(TRIM(COALESCE(nombre, ''))) NOT LIKE '%OFICINA%'")
                ->pluck('id_valora_mas')
                ->map(fn($id) => (int) $id)
                ->filter(fn($id) => isset($existingDbIds[$id]))
                ->unique()
                ->sort()
                ->values()
                ->all();

            if (!empty($svmIds)) {
                $cachedIds = $svmIds;
                return $cachedIds;
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('No se pudieron detectar dinámicamente las BDs SVM: ' . $e->getMessage());
        }

        $cachedIds = [2, 4, 6, 8, 10, 11, 13, 15, 16, 17, 18, 19, 22, 24, 25];
        return $cachedIds;
    }

    /**
     * Obtiene dinámicamente los id_valora_mas de las sucursales MYSONDA
     * activas que ya tienen su base de datos sistema_prendario_{id} en el servidor.
     *
     * @return array<int>
     */
    public static function getActiveMysondaDbIds(): array
    {
        static $cachedMysondaIds = null;
        if ($cachedMysondaIds !== null) {
            return $cachedMysondaIds;
        }

        try {
            $schemas = \Illuminate\Support\Facades\DB::select(
                "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'sistema_prendario_%'"
            );
            $existingDbIds = [];
            foreach ($schemas as $row) {
                $suffix = str_replace('sistema_prendario_', '', (string) $row->SCHEMA_NAME);
                if (ctype_digit($suffix)) {
                    $existingDbIds[(int) $suffix] = true;
                }
            }

            $mysondaIds = Sucursal::whereNotNull('id_valora_mas')
                ->where('activo', 1)
                ->whereRaw("UPPER(TRIM(COALESCE(descripcion, ''))) = 'MYSONDA'")
                ->pluck('id_valora_mas')
                ->map(fn($id) => (int) $id)
                ->filter(fn($id) => isset($existingDbIds[$id]))
                ->unique()
                ->sort()
                ->values()
                ->all();

            $cachedMysondaIds = $mysondaIds;
            return $cachedMysondaIds;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('No se pudieron detectar dinámicamente las BDs MYSONDA: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Devuelve los modelos Sucursal MYSONDA permitidos para el usuario autenticado.
     */
    public static function getPermittedMysondaSucursales(?User $user = null, $regionalUserIdFilter = null)
    {
        $activeIds = self::getActiveMysondaDbIds();
        if (empty($activeIds)) {
            return collect();
        }

        $permittedIds = self::getPermittedSucursalIds($user, $regionalUserIdFilter);
        if (empty($permittedIds)) {
            return collect();
        }

        $allowedIds = array_values(array_intersect($activeIds, array_map('intval', $permittedIds)));
        if (empty($allowedIds)) {
            return collect();
        }

        return Sucursal::whereIn('id_valora_mas', $allowedIds)
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Check if a user can access a specific sucursal by its id_valora_mas.
     *
     * @param int|string $idValoraMas
     * @param User|null $user
     * @param int|string|null $regionalUserIdFilter
     * @return bool
     */
    public static function canAccessSucursal($idValoraMas, ?User $user = null, $regionalUserIdFilter = null): bool
    {
        $permittedIds = self::getPermittedSucursalIds($user, $regionalUserIdFilter);
        return in_array($idValoraMas, $permittedIds);
    }
}
