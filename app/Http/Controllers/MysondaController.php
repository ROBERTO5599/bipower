<?php

namespace App\Http\Controllers;

use App\Services\MysondaDataService;
use App\Services\PowerBIPermissionService;
use Illuminate\Http\Request;

class MysondaController extends Controller
{
    public function __construct(private readonly MysondaDataService $mysondaService)
    {
    }

    public function index(Request $request)
    {
        if (!$request->user()?->hasMysondaAccess()) {
            return redirect($request->user()->getFirstAuthorizedPowerBiRoute());
        }

        $regionales = PowerBIPermissionService::getRegionales();
        $regionalUserId = $request->input('regional_user_id');
        $sucursales = PowerBIPermissionService::getPermittedMysondaSucursales(null, $regionalUserId);

        $fechaInicio = $request->input('fecha_inicio', now()->toDateString());
        $fechaFin = $request->input('fecha_fin', now()->toDateString());

        return view('mysonda.index', compact(
            'fechaInicio',
            'fechaFin',
            'sucursales',
            'regionales',
            'regionalUserId'
        ));
    }

    public function data(Request $request)
    {
        if (!$request->user()?->hasMysondaAccess()) {
            return response()->json(['error' => 'No autorizado para el módulo MySonda.'], 403);
        }
        $fechaInicio = \Carbon\Carbon::parse($request->input('fecha_inicio', now()->toDateString()))->toDateString();
        $fechaFin = \Carbon\Carbon::parse($request->input('fecha_fin', now()->toDateString()))->toDateString();

        $regionalUserId = $request->input('regional_user_id');
        $sucursales = PowerBIPermissionService::getPermittedMysondaSucursales(null, $regionalUserId);

        $sucursalId = $request->input('sucursal_id');
        if (!empty($sucursalId)) {
            $sucursales = $sucursales->where('id_valora_mas', (int) $sucursalId)->values();
        }

        if ($sucursales->isEmpty()) {
            return response()->json([
                'rango' => ['fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin],
                'resumen' => null,
                'por_sucursal' => [],
                'detalles' => [],
                'errores' => [['sucursal' => 'General', 'db' => '-', 'error' => 'No hay sucursales MySonda activas o permitidas para tu usuario.']],
            ]);
        }

        $payload = $this->mysondaService->getOperacionesReport($sucursales, $fechaInicio, $fechaFin);
        return response()->json($payload);
    }

    public function depositaria(Request $request)
    {
        if (!$request->user()?->hasMysondaAccess()) {
            return response()->json(['error' => 'No autorizado para el módulo MySonda.'], 403);
        }

        $regionalUserId = $request->input('regional_user_id');
        $sucursales = PowerBIPermissionService::getPermittedMysondaSucursales(null, $regionalUserId);

        $sucursalId = $request->input('sucursal_id');
        if (!empty($sucursalId)) {
            $sucursales = $sucursales->where('id_valora_mas', (int) $sucursalId)->values();
        }

        if ($sucursales->isEmpty()) {
            return response()->json([
                'generado_en' => now()->format('Y-m-d H:i:s'),
                'total_prendas' => 0,
                'por_sucursal' => [],
                'items' => [],
                'errores' => [['sucursal' => 'General', 'db' => '-', 'error' => 'No hay sucursales MySonda activas o permitidas.']],
            ]);
        }

        $payload = $this->mysondaService->getDepositariaReport($sucursales);
        return response()->json($payload);
    }

    public function vitrina(Request $request)
    {
        if (!$request->user()?->hasMysondaAccess()) {
            return response()->json(['error' => 'No autorizado para el módulo MySonda.'], 403);
        }

        $regionalUserId = $request->input('regional_user_id');
        $sucursales = PowerBIPermissionService::getPermittedMysondaSucursales(null, $regionalUserId);

        $sucursalId = $request->input('sucursal_id');
        if (!empty($sucursalId)) {
            $sucursales = $sucursales->where('id_valora_mas', (int) $sucursalId)->values();
        }

        if ($sucursales->isEmpty()) {
            return response()->json([
                'generado_en' => now()->format('Y-m-d H:i:s'),
                'total_articulos' => 0,
                'por_sucursal' => [],
                'items' => [],
                'errores' => [['sucursal' => 'General', 'db' => '-', 'error' => 'No hay sucursales MySonda activas o permitidas.']],
            ]);
        }

        $payload = $this->mysondaService->getVitrinaReport($sucursales);
        return response()->json($payload);
    }
}
