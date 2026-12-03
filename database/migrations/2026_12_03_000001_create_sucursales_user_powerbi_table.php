<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sucursales_user_powerbi')) {
            Schema::create('sucursales_user_powerbi', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('sucursal_id');
                $table->timestamps();

                $table->unique(['user_id', 'sucursal_id'], 'uniq_user_sucursal_pbi');
                $table->index('user_id', 'idx_pbi_suc_user');
                $table->index('sucursal_id', 'idx_pbi_suc_sucursal');
            });
        }

        if (Schema::hasTable('roles')) {
            $now = now();
            $nuevosRoles = [
                [
                    'nombre' => 'Líder PowerBi',
                    'descripcion' => 'Acceso a los módulos Power BI asignados únicamente en las sucursales seleccionadas',
                ],
                [
                    'nombre' => 'Auditor PowerBi',
                    'descripcion' => 'Acceso de auditoría Power BI únicamente en las sucursales seleccionadas',
                ],
            ];

            foreach ($nuevosRoles as $rol) {
                $exists = DB::table('roles')
                    ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($rol['nombre'])])
                    ->exists();

                if (!$exists) {
                    DB::table('roles')->insert([
                        'nombre' => $rol['nombre'],
                        'descripcion' => $rol['descripcion'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sucursales_user_powerbi');

        if (Schema::hasTable('roles')) {
            DB::table('roles')
                ->whereIn('nombre', ['Líder PowerBi', 'Auditor PowerBi'])
                ->delete();
        }
    }
};
