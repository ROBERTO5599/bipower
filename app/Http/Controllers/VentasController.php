<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use App\Models\Sucursal;

use App\Services\PowerBIPermissionService;

class VentasController extends Controller
{
    public function index(Request $request)
    {
        $fechaInicio = now()->startOfMonth()->toDateString();
        $fechaFin = now()->toDateString();
        $regionales = PowerBIPermissionService::getRegionales();
        $regionalUserId = $request->input('regional_user_id');
        $sucursales = PowerBIPermissionService::getPermittedSucursales(null, $regionalUserId);

        return view('ventas.index', compact('fechaInicio', 'fechaFin', 'sucursales', 'regionales', 'regionalUserId'));
    }

    public function data(Request $request)
    {
        $fechaInicioRaw = $request->input('fecha_inicio', now()->startOfMonth()->toDateString());
        $fechaFinRaw = $request->input('fecha_fin', now()->toDateString());

        // Estandarizar al formato compatible para MySQL sin importar cómo llegue del front
        $fechaInicio = \Carbon\Carbon::parse($fechaInicioRaw)->startOfDay()->toDateTimeString();
        $fechaFinQuery = \Carbon\Carbon::parse($fechaFinRaw)->endOfDay()->toDateTimeString();
        $sucursalId = $request->input('sucursal_id');
        $regionalUserId = $request->input('regional_user_id');
        $filtroAutovaluado = strtolower((string) $request->input('autovaluado', 'todos'));

        $sucursales = PowerBIPermissionService::getPermittedSucursales(null, $regionalUserId);

        if ($sucursalId) {
            $sucursales = $sucursales->where('id_valora_mas', $sucursalId);
        }

        // Detectar en una sola consulta qué bases de sucursal tienen la columna varios.autovaluado
        $dbsConAutovaluado = collect();
        if ($sucursales->isNotEmpty()) {
            $dbNamesCheck = $sucursales->map(fn($s) => 'sistema_prendario_' . $s->id_valora_mas)->values()->all();
            $phCheck = implode(',', array_fill(0, count($dbNamesCheck), '?'));
            $dbsConAutovaluado = collect(DB::select(
                "SELECT TABLE_SCHEMA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA IN ({$phCheck}) AND TABLE_NAME = 'varios' AND COLUMN_NAME = 'autovaluado'",
                $dbNamesCheck
            ))->pluck('TABLE_SCHEMA')->flip();
        }

        $baseConfig = Config::get('database.connections.mysql');

        // Métricas de Ventas
        $ventasTotales = 0;
        $totalTickets = 0;
        $utilidadBruta = 0;
        $totalRegistrosProcesados = 0;
        
        $descuentoTotal = 0;
        $precioListaSuma = 0; // Para calcular correctamente el total descontado vs real
        $ticketsConDescuento = 0;
        
        $totalEfectivo = 0;
        $totalTarjeta = 0;
        $montoPrestamo = 0;
        $contratosEfectivo = 0;
        $contratosTarjeta = 0;
        
        // Comision estimada TPV
        $comisionTPV = 0.035; // 3.5%

        // Ventas por familia según el requerimiento (Oro, remate, varios, mayoreo/redes - asumiendo códigos estándar temporalmente)
        $ventasFamilia = [
            'Oro' => ['ventas' => 0, 'utilidad' => 0, 'descuento' => 0],
            'Varios' => ['ventas' => 0, 'utilidad' => 0, 'descuento' => 0],
            'Autos' => ['ventas' => 0, 'utilidad' => 0, 'descuento' => 0]
        ];

        // Desgloses detallados para KPIs
        $desgloseVentas = [
            'venta' => [
                'monto' => 0, 'prestamo' => 0, 'utilidad' => 0, 'descuento' => 0, 'cantidad' => 0, 'efectivo' => 0, 'tarjeta' => 0,
                'detalles' => [
                    'Oro' => ['monto' => 0, 'cantidad' => 0],
                    'Plata' => ['monto' => 0, 'cantidad' => 0],
                    'Varios' => ['monto' => 0, 'cantidad' => 0],
                    'Autos' => ['monto' => 0, 'cantidad' => 0]
                ]
            ],
            'apartado' => [
                'monto' => 0, 'prestamo' => 0, 'utilidad' => 0, 'descuento' => 0, 'cantidad' => 0, 'efectivo' => 0, 'tarjeta' => 0,
                'detalles' => [
                    'Oro' => ['monto' => 0, 'cantidad' => 0],
                    'Plata' => ['monto' => 0, 'cantidad' => 0],
                    'Varios' => ['monto' => 0, 'cantidad' => 0],
                    'Autos' => ['monto' => 0, 'cantidad' => 0]
                ]
            ],
            'credito' => [
                'monto' => 0, 'prestamo' => 0, 'utilidad' => 0, 'descuento' => 0, 'cantidad' => 0, 'efectivo' => 0, 'tarjeta' => 0,
                'detalles' => [
                    'Oro' => ['monto' => 0, 'cantidad' => 0],
                    'Plata' => ['monto' => 0, 'cantidad' => 0],
                    'Varios' => ['monto' => 0, 'cantidad' => 0],
                    'Autos' => ['monto' => 0, 'cantidad' => 0]
                ]
            ]
        ];

        $desgloseFamilias = [
            'Oro' => ['monto' => 0, 'prestamo' => 0, 'utilidad' => 0, 'descuento' => 0, 'cantidad' => 0, 'efectivo' => 0, 'tarjeta' => 0],
            'Varios' => ['monto' => 0, 'prestamo' => 0, 'utilidad' => 0, 'descuento' => 0, 'cantidad' => 0, 'efectivo' => 0, 'tarjeta' => 0],
            'Autos' => ['monto' => 0, 'prestamo' => 0, 'utilidad' => 0, 'descuento' => 0, 'cantidad' => 0, 'efectivo' => 0, 'tarjeta' => 0]
        ];

        // Para gráficos por sucursal
        $sucLabels = [];
        $sucVentasOro = [];
        $sucVentasVarios = [];
        $sucVentasAutos = [];

        // Tablas Top Artículos por Categoría
        $articulosMetalData = [];
        $articulosVariosData = [];
        $articulosAutosData = [];

        foreach ($sucursales as $sucursal) {

            $dbName = 'sistema_prendario_' . $sucursal->id_valora_mas;
            $connectionName = 'ventas_dynamic_' . $sucursal->id_valora_mas;

            $sucVentasTempOro = 0;
            $sucVentasTempVarios = 0;
            $sucVentasTempAutos = 0;

            try {

                $config = $baseConfig;
                $config['database'] = $dbName;
                Config::set("database.connections.{$connectionName}", $config);
                DB::purge($connectionName);

                $tieneColAuto = $dbsConAutovaluado->has($dbName);
                $autoVariosExpr = $tieneColAuto ? 'COALESCE(va.autovaluado, 0)' : '0';
                $autoArtExpr = $tieneColAuto ? 'COALESCE(art.autovaluado, 0)' : '0';

                // 1. Obtener Ventas, Utilidad, Descuentos, Efectivo y Tarjeta usando UNION ALL optimizado
                $rows = DB::connection($connectionName)->select("
                    SELECT ve.cod_tipo_prenda, COALESCE(pre.prenda, 'ALHAJA') as prenda, COALESCE(al.prestamo, 0) as prestamo, COALESCE(dv.descuento, 0) as descuento, 
                           COALESCE(dv.venta10, dv.precio - COALESCE(dv.descuento, 0)) as venta10, 
                           COALESCE(mo.monto_efectivo, 0) as monto_efectivo, COALESCE(mo.monto_tarjeta, 0) as monto_tarjeta, 'venta' as origen, COALESCE(al.kilataje, 0) as kilataje, COALESCE(al.cod_prenda, 0) as cod_prenda, 0 as autovaluado
                    FROM detalle_venta dv 
                    INNER JOIN ventas ve ON ve.cod_venta = dv.cod_venta
                    LEFT JOIN alhajas al ON al.cod_alhaja = dv.cod_prenda
                    LEFT JOIN prendas pre ON pre.cod_prenda = al.cod_prenda
                    LEFT JOIN movimientos mo ON mo.cod_movimiento = ve.cod_movimiento 
                    WHERE ve.f_cancela IS NULL AND COALESCE(dv.activo, 1) = 1 AND ve.cod_tipo_prenda = 1 AND ve.f_venta BETWEEN ? AND ?
                    UNION ALL
                    SELECT ve.cod_tipo_prenda, COALESCE(pre.prenda, 'VARIOS') as prenda, COALESCE(va.prestamo, 0) as prestamo, COALESCE(dv.descuento, 0) as descuento, 
                           COALESCE(dv.venta10, dv.precio - COALESCE(dv.descuento, 0)) as venta10, 
                           COALESCE(mo.monto_efectivo, 0) as monto_efectivo, COALESCE(mo.monto_tarjeta, 0) as monto_tarjeta, 'venta' as origen, 0 as kilataje, COALESCE(va.cod_prenda, 0) as cod_prenda, {$autoVariosExpr} as autovaluado
                    FROM detalle_venta dv 
                    INNER JOIN ventas ve ON ve.cod_venta = dv.cod_venta
                    LEFT JOIN varios va ON va.cod_varios = dv.cod_prenda
                    LEFT JOIN prendas pre ON pre.cod_prenda = va.cod_prenda
                    LEFT JOIN movimientos mo ON mo.cod_movimiento = ve.cod_movimiento 
                    WHERE ve.f_cancela IS NULL AND COALESCE(dv.activo, 1) = 1 AND ve.cod_tipo_prenda = 3 AND ve.f_venta BETWEEN ? AND ?
                    UNION ALL
                    SELECT ve.cod_tipo_prenda, COALESCE(pre.prenda, 'AUTO') as prenda, COALESCE(au.prestamo, 0) as prestamo, COALESCE(dv.descuento, 0) as descuento, 
                           COALESCE(dv.venta10, dv.precio - COALESCE(dv.descuento, 0)) as venta10, 
                           COALESCE(mo.monto_efectivo, 0) as monto_efectivo, COALESCE(mo.monto_tarjeta, 0) as monto_tarjeta, 'venta' as origen, 0 as kilataje, COALESCE(au.cod_prenda, 0) as cod_prenda, 0 as autovaluado
                    FROM detalle_venta dv 
                    INNER JOIN ventas ve ON ve.cod_venta = dv.cod_venta
                    LEFT JOIN autos au ON au.cod_auto = dv.cod_prenda
                    LEFT JOIN prendas pre ON pre.cod_prenda = au.cod_prenda
                    LEFT JOIN movimientos mo ON mo.cod_movimiento = ve.cod_movimiento 
                    WHERE ve.f_cancela IS NULL AND COALESCE(dv.activo, 1) = 1 AND ve.cod_tipo_prenda = 2 AND ve.f_venta BETWEEN ? AND ?
                    UNION ALL   
                    SELECT ap.cod_tipo_prenda, COALESCE(pre.prenda, 'ALHAJA') as prenda, COALESCE(al.prestamo, 0) as prestamo, COALESCE(da.descuento, 0) as descuento, 
                           COALESCE(al.precio, apg.monto, ap.total, 0) as venta10, 
                           COALESCE(mo.monto_efectivo, 0) as monto_efectivo, COALESCE(mo.monto_tarjeta, 0) as monto_tarjeta, 'apartado' as origen, COALESCE(al.kilataje, 0) as kilataje, COALESCE(al.cod_prenda, 0) as cod_prenda, 0 as autovaluado
                    FROM apartado_pagos apg 
                    INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado 
                    INNER JOIN detalle_apartado da ON da.cod_apartado = ap.cod_apartado
                    LEFT JOIN alhajas al ON al.cod_alhaja = da.cod_prenda
                    LEFT JOIN prendas pre ON pre.cod_prenda = al.cod_prenda
                    LEFT JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento 
                    WHERE mo.cod_tipo_movimiento=12 AND apg.f_cancela IS NULL AND ap.cod_tipo_prenda = 1 AND apg.f_pago BETWEEN ? AND ?
                    UNION ALL
                    SELECT ap.cod_tipo_prenda, COALESCE(pre.prenda, 'AUTO') as prenda, COALESCE(au.prestamo, 0) as prestamo, COALESCE(da.descuento, 0) as descuento, 
                           COALESCE(au.precio, apg.monto, ap.total, 0) as venta10, 
                           COALESCE(mo.monto_efectivo, 0) as monto_efectivo, COALESCE(mo.monto_tarjeta, 0) as monto_tarjeta, 'apartado' as origen, 0 as kilataje, COALESCE(au.cod_prenda, 0) as cod_prenda, 0 as autovaluado
                    FROM apartado_pagos apg 
                    INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado 
                    INNER JOIN detalle_apartado da ON da.cod_apartado = ap.cod_apartado
                    LEFT JOIN autos au ON au.cod_auto = da.cod_prenda
                    LEFT JOIN prendas pre ON pre.cod_prenda = au.cod_prenda
                    LEFT JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento 
                    WHERE mo.cod_tipo_movimiento=12 AND apg.f_cancela IS NULL AND ap.cod_tipo_prenda = 2 AND apg.f_pago BETWEEN ? AND ?
                    UNION ALL
                    SELECT ap.cod_tipo_prenda, COALESCE(pre.prenda, 'VARIOS') as prenda, COALESCE(va.prestamo, 0) as prestamo, COALESCE(da.descuento, 0) as descuento, 
                           COALESCE(va.precio, apg.monto, ap.total, 0) as venta10, 
                           COALESCE(mo.monto_efectivo, 0) as monto_efectivo, COALESCE(mo.monto_tarjeta, 0) as monto_tarjeta, 'apartado' as origen, 0 as kilataje, COALESCE(va.cod_prenda, 0) as cod_prenda, {$autoVariosExpr} as autovaluado
                    FROM apartado_pagos apg 
                    INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado
                    INNER JOIN detalle_apartado da ON da.cod_apartado = ap.cod_apartado
                    LEFT JOIN varios va ON va.cod_varios = da.cod_prenda
                    LEFT JOIN prendas pre ON pre.cod_prenda = va.cod_prenda
                    LEFT JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento 
                    WHERE mo.cod_tipo_movimiento=12 AND apg.f_cancela IS NULL AND ap.cod_tipo_prenda = 3 AND apg.f_pago BETWEEN ? AND ?
                    UNION ALL
                    SELECT mo.cod_tipo_prenda, COALESCE(pre.prenda, 'VARIOS') as prenda, COALESCE(art.prestamo, 0) as prestamo, 0 as descuento, COALESCE(op.monto_total, 0) as venta10, 
                           COALESCE(mo.monto_efectivo, 0) as monto_efectivo, COALESCE(mo.monto_tarjeta, 0) as monto_tarjeta, 'credito' as origen, 0 as kilataje, COALESCE(art.cod_prenda, 0) as cod_prenda, {$autoArtExpr} as autovaluado
                    FROM movimientos mo
                    INNER JOIN creditos op ON op.cod_credito = mo.cod_contrato
                    LEFT JOIN varios art ON art.cod_varios = op.cod_varios
                    LEFT JOIN prendas pre ON pre.cod_prenda = art.cod_prenda
                    WHERE mo.cod_estatus IN (1,2) AND mo.cod_tipo_movimiento = 21 AND mo.f_alta BETWEEN ? AND ?
                ", [
                    $fechaInicio, $fechaFinQuery, $fechaInicio, $fechaFinQuery,
                    $fechaInicio, $fechaFinQuery, $fechaInicio, $fechaFinQuery,
                    $fechaInicio, $fechaFinQuery, $fechaInicio, $fechaFinQuery,
                    $fechaInicio, $fechaFinQuery
                ]);

                foreach ($rows as $r) {
                    $esAutovaluado = ((int) ($r->autovaluado ?? 0)) === 1;
                    if (($filtroAutovaluado === 'si' || $filtroAutovaluado === '1') && !$esAutovaluado) {
                        continue;
                    }
                    if (($filtroAutovaluado === 'no' || $filtroAutovaluado === '0') && $esAutovaluado) {
                        continue;
                    }
                    $totalRegistrosProcesados++;
                    
                    $vtaReal = (float) $r->venta10;
                    $descuento = (float) $r->descuento;
                    $prestamo = (float) $r->prestamo;
                    $utilidadItem = $vtaReal - $prestamo;
                    $efectivoItem = (float) $r->monto_efectivo;
                    $tarjetaItem = (float) $r->monto_tarjeta;
                    $origen = $r->origen;
                    
                    $ventasTotales += $vtaReal;
                    $utilidadBruta += $utilidadItem;
                    
                    $descuentoTotal += $descuento;
                    if ($descuento > 0) {
                        $ticketsConDescuento++;
                    }
                    $precioListaSuma += ($vtaReal + $descuento);

                    $totalEfectivo += $efectivoItem;
                    $totalTarjeta += $tarjetaItem;
                    $montoPrestamo += $prestamo;

                    if ($efectivoItem > 0) {
                        $contratosEfectivo++;
                    }
                    if ($tarjetaItem > 0) {
                        $contratosTarjeta++;
                    }

                    // Clasificación de familias
                    $familiaStr = 'Varios';
                    if ($r->cod_tipo_prenda == 1) { $familiaStr = 'Oro'; $sucVentasTempOro += $vtaReal; }
                    elseif ($r->cod_tipo_prenda == 2) { $familiaStr = 'Autos'; $sucVentasTempAutos += $vtaReal; }
                    else { $sucVentasTempVarios += $vtaReal; }

                    $ventasFamilia[$familiaStr]['ventas'] += $vtaReal;
                    $ventasFamilia[$familiaStr]['utilidad'] += $utilidadItem;
                    $ventasFamilia[$familiaStr]['descuento'] += $descuento;

                    // Clasificación de familia específica para el desglose interno
                    $subFamiliaStr = 'Varios';
                    if ($r->cod_tipo_prenda == 1) {
                        $kilataje = (int) ($r->kilataje ?? 0);
                        if ($kilataje >= 500 && $kilataje <= 999) {
                            $subFamiliaStr = 'Plata';
                        } else {
                            $subFamiliaStr = 'Oro';
                        }
                    } elseif ($r->cod_tipo_prenda == 2) {
                        $subFamiliaStr = 'Autos';
                    }

                    // Acumular desglose por tipo
                    if (isset($desgloseVentas[$origen])) {
                        $desgloseVentas[$origen]['monto'] += $vtaReal;
                        $desgloseVentas[$origen]['prestamo'] += $prestamo;
                        $desgloseVentas[$origen]['utilidad'] += $utilidadItem;
                        $desgloseVentas[$origen]['descuento'] += $descuento;
                        $desgloseVentas[$origen]['cantidad']++;
                        $desgloseVentas[$origen]['efectivo'] += $efectivoItem;
                        $desgloseVentas[$origen]['tarjeta'] += $tarjetaItem;

                        // Acumular detalle por familia
                        if (isset($desgloseVentas[$origen]['detalles'][$subFamiliaStr])) {
                            $desgloseVentas[$origen]['detalles'][$subFamiliaStr]['monto'] += $vtaReal;
                            $desgloseVentas[$origen]['detalles'][$subFamiliaStr]['cantidad']++;
                        }
                    }

                    // Acumular desglose por familia
                    if (isset($desgloseFamilias[$familiaStr])) {
                        $desgloseFamilias[$familiaStr]['monto'] += $vtaReal;
                        $desgloseFamilias[$familiaStr]['prestamo'] += $prestamo;
                        $desgloseFamilias[$familiaStr]['utilidad'] += $utilidadItem;
                        $desgloseFamilias[$familiaStr]['descuento'] += $descuento;
                        $desgloseFamilias[$familiaStr]['cantidad']++;
                        $desgloseFamilias[$familiaStr]['efectivo'] += $efectivoItem;
                        $desgloseFamilias[$familiaStr]['tarjeta'] += $tarjetaItem;
                    }

                    // Acumular para Top Artículos divididos por categorías (Metal, Varios, Autos)
                    $nombrePrenda = $r->prenda ? $r->prenda : 'Item no registrado';
                    $prendaItem = [
                        'nombre' => $nombrePrenda,
                        'cod_prenda' => $r->cod_prenda,
                        'cod_tipo_prenda' => (int) $r->cod_tipo_prenda,
                        'cantidad' => 0,
                        'ventas' => 0,
                        'utilidad' => 0,
                        'descuento' => 0
                    ];

                    if ($r->cod_tipo_prenda == 1) { // Metal (Oro / Plata)
                        if (!isset($articulosMetalData[$nombrePrenda])) {
                            $articulosMetalData[$nombrePrenda] = $prendaItem;
                        }
                        $articulosMetalData[$nombrePrenda]['cantidad']++;
                        $articulosMetalData[$nombrePrenda]['ventas'] += $vtaReal;
                        $articulosMetalData[$nombrePrenda]['utilidad'] += $utilidadItem;
                        $articulosMetalData[$nombrePrenda]['descuento'] += $descuento;
                    } elseif ($r->cod_tipo_prenda == 2) { // Autos
                        if (!isset($articulosAutosData[$nombrePrenda])) {
                            $articulosAutosData[$nombrePrenda] = $prendaItem;
                        }
                        $articulosAutosData[$nombrePrenda]['cantidad']++;
                        $articulosAutosData[$nombrePrenda]['ventas'] += $vtaReal;
                        $articulosAutosData[$nombrePrenda]['utilidad'] += $utilidadItem;
                        $articulosAutosData[$nombrePrenda]['descuento'] += $descuento;
                    } else { // Varios / Mercancía General
                        if (!isset($articulosVariosData[$nombrePrenda])) {
                            $articulosVariosData[$nombrePrenda] = $prendaItem;
                        }
                        $articulosVariosData[$nombrePrenda]['cantidad']++;
                        $articulosVariosData[$nombrePrenda]['ventas'] += $vtaReal;
                        $articulosVariosData[$nombrePrenda]['utilidad'] += $utilidadItem;
                        $articulosVariosData[$nombrePrenda]['descuento'] += $descuento;
                    }
                }

                // Información consolidada para la sucursal actual
                $sucLabels[] = $sucursal->nombre;
                $sucVentasOro[] = $sucVentasTempOro;
                $sucVentasVarios[] = $sucVentasTempVarios;
                $sucVentasAutos[] = $sucVentasTempAutos;

            } catch (\Exception $e) {
                Log::error("Error en modulo ventas sucursal {$sucursal->nombre}: " . $e->getMessage());
            }
        }

        // =========================
        // CALCULO DE KPIs GLOBALES
        // =========================
        $ticketPromedio = $totalTickets > 0 ? $ventasTotales / $totalTickets : 0;
        $margenVenta = $ventasTotales > 0 ? ($utilidadBruta / $ventasTotales) * 100 : 0;
        
        $porcentajeDescuentoTotal = $ventasTotales > 0 ? ($descuentoTotal / $ventasTotales) * 100 : 0;
        $ticketsConDescuentoPrc = $totalTickets > 0 ? ($ticketsConDescuento / $totalTickets) * 100 : 0;
        
        $ventasPagosTotales = $totalEfectivo + $totalTarjeta;
        $porcentajeTarjeta = $ventasPagosTotales > 0 ? ($totalTarjeta / $ventasPagosTotales) * 100 : 0;
        $porcentajeEfectivo = $ventasPagosTotales > 0 ? ($totalEfectivo / $ventasPagosTotales) * 100 : 0;
        $montoComisionTPV = $totalTarjeta * $comisionTPV;

        // Top 10 Metal Más Vendidos
        $topArticulosMetal = array_values($articulosMetalData);
        usort($topArticulosMetal, fn($a, $b) => $b['ventas'] <=> $a['ventas']);
        $topArticulosMetal = array_slice($topArticulosMetal, 0, 10);

        // Top 10 Varios Más Vendidos
        $topArticulosVarios = array_values($articulosVariosData);
        usort($topArticulosVarios, fn($a, $b) => $b['ventas'] <=> $a['ventas']);
        $topArticulosVarios = array_slice($topArticulosVarios, 0, 10);

        // Top 10 Autos Más Vendidos
        $topArticulosAutos = array_values($articulosAutosData);
        usort($topArticulosAutos, fn($a, $b) => $b['ventas'] <=> $a['ventas']);
        $topArticulosAutos = array_slice($topArticulosAutos, 0, 10);

        // Top 10 Mayor Margen %
        $allArticulos = array_merge(
            array_values($articulosMetalData),
            array_values($articulosVariosData),
            array_values($articulosAutosData)
        );
        foreach ($allArticulos as $k => $item) {
            $allArticulos[$k]['margen_prc'] = $item['ventas'] > 0 ? ($item['utilidad'] / $item['ventas']) * 100 : 0;
        }
        usort($allArticulos, fn($a, $b) => $b['margen_prc'] <=> $a['margen_prc']);
        $topArticulosMargen = array_slice($allArticulos, 0, 10);

        return response()->json([
            // KPIs Principales
            'ventasTotales' => $ventasTotales,
            'totalRegistrosProcesados' => $totalRegistrosProcesados,
            'totalTickets' => $totalRegistrosProcesados,
            'montoPrestamo' => $montoPrestamo,
            'ticketPromedio' => $ticketPromedio,
            'utilidadBruta' => $utilidadBruta,
            'margenVentaPorcentaje' => $margenVenta,

            // Descuentos
            'montoDescuentoTotal' => $descuentoTotal,
            'ticketsConDescuento' => $ticketsConDescuento,
            'porcentajeDescuentoTotal' => $porcentajeDescuentoTotal,
            'ticketsConDescuentoPorcentaje' => $ticketsConDescuentoPrc,

            // Pagos
            'pagosEfectivo' => $totalEfectivo,
            'pagosEfectivoPorcentaje' => $porcentajeEfectivo,
            'contratosEfectivo' => $contratosEfectivo,
            'pagosTarjeta' => $totalTarjeta,
            'pagosTarjetaPorcentaje' => $porcentajeTarjeta,
            'contratosTarjeta' => $contratosTarjeta,
            'comisionTPVEst' => $montoComisionTPV,

            // Desgloses detallados
            'desgloseVentas' => $desgloseVentas,
            'desgloseFamilias' => $desgloseFamilias,

            // Tablas / Rankings (3 Top 10 Más Vendidos por Categoría)
            'topArticulosMetal' => $topArticulosMetal,
            'topArticulosVarios' => $topArticulosVarios,
            'topArticulosAutos' => $topArticulosAutos,
            'topArticulosImporte' => $topArticulosVarios,
            'topArticulosMargen' => $topArticulosMetal,

            // Chart Familia (Apilada vs Utilidad)
            'chartVentasFamilia' => [
                'labels' => ['Oro', 'Varios', 'Autos'],
                'ventas' => [
                    $ventasFamilia['Oro']['ventas'], 
                    $ventasFamilia['Varios']['ventas'], 
                    $ventasFamilia['Autos']['ventas']
                ],
                'utilidades' => [
                    $ventasFamilia['Oro']['utilidad'], 
                    $ventasFamilia['Varios']['utilidad'], 
                    $ventasFamilia['Autos']['utilidad']
                ]
            ],

            // Chart Sucursales Barra Apilada (Familia)
            'chartVentasSucursal' => [
                'labels' => $sucLabels,
                'ventasOro' => $sucVentasOro,
                'ventasVarios' => $sucVentasVarios,
                'ventasAutos' => $sucVentasAutos
            ],

            'chartMetodosPago' => [
                'labels' => ['Efectivo', 'Tarjeta'],
                'data' => [$totalEfectivo, $totalTarjeta]
            ]
        ]);
    }

    public function topMarcas(Request $request)
    {
        $codPrenda = $request->input('cod_prenda');
        $prendaNombre = trim((string) $request->input('prenda_nombre', ''));
        $codTipoPrenda = (int) $request->input('cod_tipo_prenda', 0);
        $fechaInicioRaw = $request->input('fecha_inicio', now()->startOfMonth()->toDateString());
        $fechaFinRaw = $request->input('fecha_fin', now()->toDateString());
        $fechaInicio = \Carbon\Carbon::parse($fechaInicioRaw)->startOfDay()->toDateTimeString();
        $fechaFinQuery = \Carbon\Carbon::parse($fechaFinRaw)->endOfDay()->toDateTimeString();
        $sucursalId = $request->input('sucursal_id');
        $regionalUserId = $request->input('regional_user_id');

        $sucursalesSeleccionadas = PowerBIPermissionService::getPermittedSucursales(null, $regionalUserId);
        if ($sucursalId) {
            $sucursalesSeleccionadas = $sucursalesSeleccionadas->where('id_valora_mas', $sucursalId);
        }

        $baseConfig = Config::get('database.connections.mysql');
        $rankingsMarcas = [];
        $usarNombre = $prendaNombre !== '';
        $esMetal = ($codTipoPrenda === 1);

        foreach ($sucursalesSeleccionadas as $sucursal) {
            $dbName = 'sistema_prendario_' . $sucursal->id_valora_mas;
            $connectionName = 'dynamic_kpi_marcas_ventas_' . $sucursal->id_valora_mas;

            try {
                if ($baseConfig) {
                    $config = $baseConfig;
                    $config['database'] = $dbName;
                    Config::set("database.connections.{$connectionName}", $config);
                    DB::purge($connectionName);
                } else {
                    throw new \Exception("Base MySQL configuration not found.");
                }

                if ($esMetal) {
                    $condAlhaja1 = $usarNombre
                        ? "(UPPER(TRIM(COALESCE(NULLIF(TRIM(pre.prenda), ''), 'ALHAJA'))) = UPPER(TRIM(:prendaNombre1))" . (!empty($codPrenda) ? " OR al.cod_prenda = :codPrenda1" : "") . ")"
                        : "al.cod_prenda = :codPrenda1";
                    $condAlhaja2 = $usarNombre
                        ? "(UPPER(TRIM(COALESCE(NULLIF(TRIM(pre.prenda), ''), 'ALHAJA'))) = UPPER(TRIM(:prendaNombre2))" . (!empty($codPrenda) ? " OR al.cod_prenda = :codPrenda2" : "") . ")"
                        : "al.cod_prenda = :codPrenda2";

                    $bindingsMetal = [
                        ':fIni1' => $fechaInicio, ':fFin1' => $fechaFinQuery,
                        ':fIni2' => $fechaInicio, ':fFin2' => $fechaFinQuery,
                    ];
                    if ($usarNombre) {
                        $bindingsMetal[':prendaNombre1'] = $prendaNombre;
                        $bindingsMetal[':prendaNombre2'] = $prendaNombre;
                    }
                    if (!empty($codPrenda) || !$usarNombre) {
                        $bindingsMetal[':codPrenda1'] = $codPrenda;
                        $bindingsMetal[':codPrenda2'] = $codPrenda;
                    }

                    $topKilatajeQ = DB::connection($connectionName)->select("
                        SELECT t.kilataje, SUM(t.total_movs) as total_movs, SUM(t.monto) as monto
                        FROM (
                            SELECT COALESCE(al.kilataje, 0) as kilataje,
                                   COUNT(dv.cod_prenda) as total_movs,
                                   SUM(COALESCE(dv.venta10, dv.precio - COALESCE(dv.descuento, 0))) as monto
                            FROM detalle_venta dv
                            INNER JOIN ventas ve ON ve.cod_venta = dv.cod_venta
                            LEFT JOIN alhajas al ON al.cod_alhaja = dv.cod_prenda
                            LEFT JOIN prendas pre ON pre.cod_prenda = al.cod_prenda
                            WHERE ve.f_cancela IS NULL
                              AND COALESCE(dv.activo, 1) = 1
                              AND ve.cod_tipo_prenda = 1
                              AND {$condAlhaja1}
                              AND ve.f_venta BETWEEN :fIni1 AND :fFin1
                            GROUP BY COALESCE(al.kilataje, 0)

                            UNION ALL

                            SELECT COALESCE(al.kilataje, 0) as kilataje,
                                   COUNT(da.cod_prenda) as total_movs,
                                   SUM(COALESCE(al.precio, apg.monto, ap.total, 0)) as monto
                            FROM apartado_pagos apg
                            INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado
                            INNER JOIN detalle_apartado da ON da.cod_apartado = ap.cod_apartado
                            LEFT JOIN alhajas al ON al.cod_alhaja = da.cod_prenda
                            LEFT JOIN prendas pre ON pre.cod_prenda = al.cod_prenda
                            INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento
                            WHERE mo.cod_tipo_movimiento = 12
                              AND apg.f_cancela IS NULL
                              AND ap.cod_tipo_prenda = 1
                              AND {$condAlhaja2}
                              AND apg.f_pago BETWEEN :fIni2 AND :fFin2
                            GROUP BY COALESCE(al.kilataje, 0)
                        ) as t
                        GROUP BY t.kilataje
                        ORDER BY total_movs DESC
                    ", $bindingsMetal);

                    foreach ($topKilatajeQ as $row) {
                        $k = (int) round((float) ($row->kilataje ?? 0));
                        if ($k >= 8 && $k <= 26) {
                            $label = "ORO {$k}K";
                        } elseif ($k >= 500 && $k <= 999) {
                            $label = "PLATA {$k}";
                        } elseif ($k > 0) {
                            $label = "{$k}K";
                        } else {
                            $label = 'SIN KILATAJE';
                        }

                        if (!isset($rankingsMarcas[$label])) {
                            $rankingsMarcas[$label] = ['marca' => $label, 'total' => 0, 'monto' => 0];
                        }
                        $rankingsMarcas[$label]['total'] += (int) $row->total_movs;
                        $rankingsMarcas[$label]['monto'] += (float) $row->monto;
                    }

                    continue;
                }

                $condVarios = $usarNombre
                    ? '(va.cod_prenda = :codPrenda1 OR UPPER(TRIM(pre.prenda)) = UPPER(TRIM(:prendaNombre1)))'
                    : 'va.cod_prenda = :codPrenda1';
                $condAutos = $usarNombre
                    ? '(au.cod_prenda = :codPrenda2 OR UPPER(TRIM(pre.prenda)) = UPPER(TRIM(:prendaNombre2)))'
                    : 'au.cod_prenda = :codPrenda2';
                $condApVarios = $usarNombre
                    ? '(va.cod_prenda = :codPrenda3 OR UPPER(TRIM(pre.prenda)) = UPPER(TRIM(:prendaNombre3)))'
                    : 'va.cod_prenda = :codPrenda3';
                $condApAutos = $usarNombre
                    ? '(au.cod_prenda = :codPrenda4 OR UPPER(TRIM(pre.prenda)) = UPPER(TRIM(:prendaNombre4)))'
                    : 'au.cod_prenda = :codPrenda4';
                $condCredVarios = $usarNombre
                    ? '(va.cod_prenda = :codPrenda5 OR UPPER(TRIM(pre.prenda)) = UPPER(TRIM(:prendaNombre5)))'
                    : 'va.cod_prenda = :codPrenda5';

                $bindings = [
                    ':codPrenda1' => $codPrenda, ':fIni1' => $fechaInicio, ':fFin1' => $fechaFinQuery,
                    ':codPrenda2' => $codPrenda, ':fIni2' => $fechaInicio, ':fFin2' => $fechaFinQuery,
                    ':codPrenda3' => $codPrenda, ':fIni3' => $fechaInicio, ':fFin3' => $fechaFinQuery,
                    ':codPrenda4' => $codPrenda, ':fIni4' => $fechaInicio, ':fFin4' => $fechaFinQuery,
                    ':codPrenda5' => $codPrenda, ':fIni5' => $fechaInicio, ':fFin5' => $fechaFinQuery,
                ];
                if ($usarNombre) {
                    $bindings[':prendaNombre1'] = $prendaNombre;
                    $bindings[':prendaNombre2'] = $prendaNombre;
                    $bindings[':prendaNombre3'] = $prendaNombre;
                    $bindings[':prendaNombre4'] = $prendaNombre;
                    $bindings[':prendaNombre5'] = $prendaNombre;
                }

                $topMarcasQ = DB::connection($connectionName)->select("
                    SELECT UPPER(TRIM(mar.marca)) as marca, SUM(t.total_movs) as total_movs, SUM(t.monto) as monto
                    FROM (
                        SELECT va.cod_marca, COUNT(dv.cod_prenda) as total_movs, SUM(COALESCE(dv.venta10, dv.precio - COALESCE(dv.descuento, 0))) as monto
                        FROM detalle_venta dv 
                        INNER JOIN ventas ve ON ve.cod_venta = dv.cod_venta
                        INNER JOIN varios va ON va.cod_varios = dv.cod_prenda
                        LEFT JOIN prendas pre ON pre.cod_prenda = va.cod_prenda
                        WHERE ve.f_cancela IS NULL 
                          AND COALESCE(dv.activo, 1) = 1
                          AND ve.cod_tipo_prenda = 3 
                          AND {$condVarios}
                          AND ve.f_venta BETWEEN :fIni1 AND :fFin1
                        GROUP BY va.cod_marca

                        UNION ALL

                        SELECT au.cod_marca, COUNT(dv.cod_prenda) as total_movs, SUM(COALESCE(dv.venta10, dv.precio - COALESCE(dv.descuento, 0))) as monto
                        FROM detalle_venta dv 
                        INNER JOIN ventas ve ON ve.cod_venta = dv.cod_venta
                        INNER JOIN autos au ON au.cod_auto = dv.cod_prenda
                        LEFT JOIN prendas pre ON pre.cod_prenda = au.cod_prenda
                        WHERE ve.f_cancela IS NULL 
                          AND COALESCE(dv.activo, 1) = 1
                          AND ve.cod_tipo_prenda = 2 
                          AND {$condAutos}
                          AND ve.f_venta BETWEEN :fIni2 AND :fFin2
                        GROUP BY au.cod_marca

                        UNION ALL

                        SELECT va.cod_marca, COUNT(da.cod_prenda) as total_movs, SUM(COALESCE(va.precio, apg.monto, ap.total, 0)) as monto
                        FROM apartado_pagos apg 
                        INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado 
                        INNER JOIN detalle_apartado da ON da.cod_apartado = ap.cod_apartado
                        INNER JOIN varios va ON va.cod_varios = da.cod_prenda
                        LEFT JOIN prendas pre ON pre.cod_prenda = va.cod_prenda
                        INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento
                        WHERE mo.cod_tipo_movimiento = 12 
                          AND apg.f_cancela IS NULL 
                          AND ap.cod_tipo_prenda = 3 
                          AND {$condApVarios}
                          AND apg.f_pago BETWEEN :fIni3 AND :fFin3
                        GROUP BY va.cod_marca

                        UNION ALL

                        SELECT au.cod_marca, COUNT(da.cod_prenda) as total_movs, SUM(COALESCE(au.precio, apg.monto, ap.total, 0)) as monto
                        FROM apartado_pagos apg 
                        INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado 
                        INNER JOIN detalle_apartado da ON da.cod_apartado = ap.cod_apartado 
                        INNER JOIN autos au ON au.cod_auto = da.cod_prenda
                        LEFT JOIN prendas pre ON pre.cod_prenda = au.cod_prenda
                        INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento
                        WHERE mo.cod_tipo_movimiento = 12 
                          AND apg.f_cancela IS NULL 
                          AND ap.cod_tipo_prenda = 2 
                          AND {$condApAutos}
                          AND apg.f_pago BETWEEN :fIni4 AND :fFin4
                        GROUP BY au.cod_marca

                        UNION ALL

                        SELECT va.cod_marca, COUNT(DISTINCT mo.cod_movimiento) as total_movs, SUM(COALESCE(op.monto_total, 0)) as monto
                        FROM movimientos mo
                        INNER JOIN creditos op ON op.cod_credito = mo.cod_contrato
                        INNER JOIN varios va ON va.cod_varios = op.cod_varios
                        LEFT JOIN prendas pre ON pre.cod_prenda = va.cod_prenda
                        WHERE mo.cod_estatus IN (1,2) 
                          AND mo.cod_tipo_movimiento = 21 
                          AND {$condCredVarios}
                          AND mo.f_alta BETWEEN :fIni5 AND :fFin5
                        GROUP BY va.cod_marca
                    ) as t
                    INNER JOIN marcas mar ON mar.cod_marca = t.cod_marca
                    GROUP BY UPPER(TRIM(mar.marca))
                    ORDER BY total_movs DESC
                ", $bindings);

                foreach ($topMarcasQ as $row) {
                    $key = $row->marca ?: 'SIN MARCA';
                    if (!isset($rankingsMarcas[$key])) {
                        $rankingsMarcas[$key] = ['marca' => $key, 'total' => 0, 'monto' => 0];
                    }
                    $rankingsMarcas[$key]['total'] += (int)$row->total_movs;
                    $rankingsMarcas[$key]['monto'] += (float)$row->monto;
                }

            } catch (\Exception $e) {
                Log::error("Error top marcas ventas sucursal {$sucursal->nombre}: " . $e->getMessage());
                continue;
            }
        }

        // Ordenar y limitar al top 10
        usort($rankingsMarcas, function($a, $b) {
            $cmp = $b['total'] <=> $a['total'];
            return $cmp !== 0 ? $cmp : ($b['monto'] <=> $a['monto']);
        });
        $rankingsMarcas = array_slice(array_values($rankingsMarcas), 0, 10);

        return response()->json($rankingsMarcas);
    }

    /**
     * Reporte de Ventas con Artículos Auto Rematados (Autovaluados)
     * Equivalente a frmVentasAutorematados / Venta.lstVentasAutorematados del sistema de escritorio.
     */
    public function autorematados(Request $request)
    {
        set_time_limit(120);

        $fechaInicioRaw = $request->input('fecha_inicio', now()->startOfMonth()->toDateString());
        $fechaFinRaw = $request->input('fecha_fin', now()->toDateString());
        $incluirCanceladas = filter_var($request->input('incluir_canceladas', false), FILTER_VALIDATE_BOOLEAN);
        $filtroAutovaluado = strtolower((string) $request->input('autovaluado_seccion', $request->input('autovaluado', 'si')));
        if (!in_array($filtroAutovaluado, ['si', '1', 'no', '0', 'todos'], true)) {
            $filtroAutovaluado = 'si';
        }
        $soloSi = ($filtroAutovaluado === 'si' || $filtroAutovaluado === '1');
        $soloNo = ($filtroAutovaluado === 'no' || $filtroAutovaluado === '0');

        $fechaIni = \Carbon\Carbon::parse($fechaInicioRaw)->startOfDay()->toDateTimeString();
        $fechaFinExclusiva = \Carbon\Carbon::parse($fechaFinRaw)->addDay()->startOfDay()->toDateTimeString();

        $sucursalId = $request->input('sucursal_id');
        $regionalUserId = $request->input('regional_user_id');

        $sucursales = PowerBIPermissionService::getPermittedSucursales(null, $regionalUserId);
        if ($sucursalId) {
            $sucursales = $sucursales->where('id_valora_mas', $sucursalId);
        }

        if ($sucursales->isEmpty()) {
            return response()->json([
                'success' => true,
                'resumen' => [
                    'vigentes' => 0,
                    'canceladas' => 0,
                    'prestamo' => 0,
                    'avaluo' => 0,
                    'precio_lista' => 0,
                    'descuento' => 0,
                    'venta_total' => 0,
                    'utilidad' => 0,
                ],
                'registros' => [],
            ]);
        }

        // Detectar en una sola consulta qué bases existen (tabla varios) y cuáles tienen la columna varios.autovaluado
        $dbNames = $sucursales->map(fn($s) => 'sistema_prendario_' . $s->id_valora_mas)->values()->all();
        $placeholders = implode(',', array_fill(0, count($dbNames), '?'));
        $schemaRows = DB::select(
            "SELECT TABLE_SCHEMA, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA IN ({$placeholders}) AND TABLE_NAME = 'varios' AND COLUMN_NAME IN ('cod_varios', 'autovaluado')",
            $dbNames
        );
        $dbsExistentes = [];
        $dbsConColumna = [];
        foreach ($schemaRows as $sr) {
            if ($sr->COLUMN_NAME === 'cod_varios') {
                $dbsExistentes[$sr->TABLE_SCHEMA] = true;
            } elseif ($sr->COLUMN_NAME === 'autovaluado') {
                $dbsConColumna[$sr->TABLE_SCHEMA] = true;
            }
        }

        $filtroActivo = $incluirCanceladas
            ? ''
            : ' AND COALESCE(ve.activo, 1) = 1 AND ve.f_cancela IS NULL AND COALESCE(dv.activo, 1) = 1 ';

        // Ejecutar una sola consulta UNION ALL en la conexión actual (evita abrir 14 conexiones TCP remotas)
        $unions = [];
        $bindings = [];
        $sucNamesById = [];

        foreach ($sucursales as $sucursal) {
            $sId = (int) $sucursal->id_valora_mas;
            $db = 'sistema_prendario_' . $sId;
            if (!isset($dbsExistentes[$db])) {
                continue;
            }
            $tieneColumna = isset($dbsConColumna[$db]);
            if ($soloSi && !$tieneColumna) {
                continue;
            }
            $sucNamesById[$sId] = $sucursal->nombre;
            $autoExpr = $tieneColumna ? 'COALESCE(va.autovaluado, 0)' : '0';
            $autoWhere = '';
            if ($soloSi) {
                $autoWhere = ' AND COALESCE(va.autovaluado, 0) = 1 ';
            } elseif ($soloNo && $tieneColumna) {
                $autoWhere = ' AND COALESCE(va.autovaluado, 0) = 0 ';
            }

            $unions[] = "SELECT
                    {$sId} AS suc_id,
                    {$autoExpr} AS autovaluado,
                    ve.cod_venta,
                    ve.cod_movimiento,
                    ve.f_venta,
                    CASE WHEN COALESCE(ve.activo, 1) = 1 AND ve.f_cancela IS NULL THEN 'VIGENTE' ELSE 'CANCELADA' END AS estatus_venta,
                    COALESCE((
                        SELECT c.contrato
                        FROM `{$db}`.contratos c
                        WHERE (c.cod_seguimiento = va.cod_contrato OR c.cod_contrato = va.cod_contrato)
                        ORDER BY c.cod_contrato DESC
                        LIMIT 1
                    ), 0) AS contrato,
                    va.cod_varios,
                    COALESCE(va.codigo, '') AS codigo,
                    COALESCE(pr.prenda, '') AS prenda,
                    COALESCE(ma.marca, '') AS marca,
                    COALESCE(va.modelo, '') AS modelo,
                    COALESCE(va.nserie, '') AS nserie,
                    TRIM(CONCAT(COALESCE(cl.nombre, ''), ' ', COALESCE(cl.a_paterno, ''), ' ', COALESCE(cl.a_materno, ''))) AS cliente,
                    COALESCE(NULLIF(TRIM(u.nombre), ''), COALESCE(u.usuario, '')) AS vendedor,
                    COALESCE(tp.tipo_pago, '') AS tipo_pago,
                    COALESCE(va.prestamo, 0) AS prestamo,
                    COALESCE(va.avaluo, 0) AS avaluo,
                    COALESCE(dv.precio, 0) AS precio_lista,
                    COALESCE(dv.descuento, 0) AS descuento,
                    COALESCE(dv.venta10, dv.precio - COALESCE(dv.descuento, 0), 0) AS venta_total,
                    va.p_venta,
                    ve.f_cancela,
                    COALESCE(va.observaciones, '') AS observaciones
                FROM `{$db}`.ventas ve
                INNER JOIN `{$db}`.detalle_venta dv ON dv.cod_venta = ve.cod_venta
                INNER JOIN `{$db}`.varios va ON va.cod_varios = dv.cod_prenda
                LEFT JOIN `{$db}`.prendas pr ON pr.cod_prenda = va.cod_prenda
                LEFT JOIN `{$db}`.marcas ma ON ma.cod_marca = va.cod_marca
                LEFT JOIN `{$db}`.clientes cl ON cl.cod_cliente = ve.cod_cliente
                LEFT JOIN `{$db}`.usuarios u ON u.cod_usuario = ve.cod_usuario
                LEFT JOIN `{$db}`.movimientos mo ON mo.cod_movimiento = ve.cod_movimiento
                LEFT JOIN `{$db}`.tipo_pago tp ON tp.cod_tipo_pago = mo.cod_tipo_pago
                WHERE ve.cod_tipo_prenda = 3
                  {$autoWhere}
                  AND ve.f_venta >= ?
                  AND ve.f_venta < ?
                  {$filtroActivo}";
            $bindings[] = $fechaIni;
            $bindings[] = $fechaFinExclusiva;
        }

        $registros = [];
        if (!empty($unions)) {
            try {
                $rows = DB::select(implode(" UNION ALL ", $unions), $bindings);
                foreach ($rows as $r) {
                    $prestamo = round((float) $r->prestamo, 2);
                    $avaluo = round((float) $r->avaluo, 2);
                    $precioLista = round((float) $r->precio_lista, 2);
                    $descuento = round((float) $r->descuento, 2);
                    $ventaTotal = round((float) $r->venta_total, 2);

                    $esAuto = ((int) ($r->autovaluado ?? 0)) === 1;
                    $registros[] = [
                        'sucursal' => $sucNamesById[(int) $r->suc_id] ?? ('Sucursal ' . $r->suc_id),
                        'autovaluado' => $esAuto ? 1 : 0,
                        'autovaluado_label' => $esAuto ? 'Sí' : 'No',
                        'cod_venta' => (int) $r->cod_venta,
                        'cod_movimiento' => (int) $r->cod_movimiento,
                        'f_venta' => $r->f_venta ? \Carbon\Carbon::parse($r->f_venta)->format('d/m/Y') : '-',
                        'f_venta_sort' => (string) ($r->f_venta ?? ''),
                        'estatus_venta' => $r->estatus_venta,
                        'contrato' => (int) $r->contrato,
                        'cod_varios' => (int) $r->cod_varios,
                        'codigo' => trim((string) $r->codigo),
                        'prenda' => trim((string) $r->prenda),
                        'marca' => trim((string) $r->marca),
                        'modelo' => trim((string) $r->modelo),
                        'nserie' => trim((string) $r->nserie),
                        'cliente' => preg_replace('/\s+/', ' ', trim((string) $r->cliente)),
                        'vendedor' => trim((string) $r->vendedor),
                        'tipo_pago' => trim((string) $r->tipo_pago),
                        'prestamo' => $prestamo,
                        'avaluo' => $avaluo,
                        'precio_lista' => $precioLista,
                        'descuento' => $descuento,
                        'venta_total' => $ventaTotal,
                        'utilidad' => round($ventaTotal - $prestamo, 2),
                        'p_venta' => $r->p_venta ? \Carbon\Carbon::parse($r->p_venta)->format('d/m/Y') : '-',
                        'f_cancela' => $r->f_cancela ? \Carbon\Carbon::parse($r->f_cancela)->format('d/m/Y') : '-',
                        'observaciones' => trim((string) $r->observaciones),
                    ];
                }
            } catch (\Exception $e) {
                Log::error("Error ventas autorematados UNION ALL: " . $e->getMessage());
                return response()->json([
                    'success' => false,
                    'error' => $e->getMessage(),
                    'registros' => [],
                ], 500);
            }
        }

        usort($registros, function ($a, $b) {
            $cmp = strcmp($b['f_venta_sort'], $a['f_venta_sort']);
            if ($cmp !== 0) return $cmp;
            $cmp = $b['cod_venta'] <=> $a['cod_venta'];
            return $cmp !== 0 ? $cmp : ($b['cod_varios'] <=> $a['cod_varios']);
        });

        $vigentes = 0;
        $canceladas = 0;
        $sumPrestamo = 0.0;
        $sumAvaluo = 0.0;
        $sumPrecioLista = 0.0;
        $sumDescuento = 0.0;
        $sumVentaTotal = 0.0;

        foreach ($registros as &$reg) {
            unset($reg['f_venta_sort']);
            if (strtoupper($reg['estatus_venta']) === 'VIGENTE') {
                $vigentes++;
                $sumPrestamo += $reg['prestamo'];
                $sumAvaluo += $reg['avaluo'];
                $sumPrecioLista += $reg['precio_lista'];
                $sumDescuento += $reg['descuento'];
                $sumVentaTotal += $reg['venta_total'];
            } else {
                $canceladas++;
            }
        }
        unset($reg);

        return response()->json([
            'success' => true,
            'autovaluado_filtro' => $soloSi ? 'si' : ($soloNo ? 'no' : 'todos'),
            'resumen' => [
                'vigentes' => $vigentes,
                'canceladas' => $canceladas,
                'prestamo' => round($sumPrestamo, 2),
                'avaluo' => round($sumAvaluo, 2),
                'precio_lista' => round($sumPrecioLista, 2),
                'descuento' => round($sumDescuento, 2),
                'venta_total' => round($sumVentaTotal, 2),
                'utilidad' => round($sumVentaTotal - $sumPrestamo, 2),
            ],
            'registros' => $registros,
        ]);
    }
}