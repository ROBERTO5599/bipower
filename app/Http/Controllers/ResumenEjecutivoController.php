<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use App\Models\Sucursal;

use App\Services\PowerBIPermissionService;

class ResumenEjecutivoController extends Controller
{
    public function index(Request $request)
    {
        $regionales = PowerBIPermissionService::getRegionales();
        $regionalUserId = $request->input('regional_user_id');
        // MODIFICACIÓN: Filtrar solo sucursales que existen y permitidas
        $idsQueFuncionan = PowerBIPermissionService::getActiveSvmDbIds();
        $permittedIds = PowerBIPermissionService::getPermittedSucursalIds(null, $regionalUserId);
        $sucursales = Sucursal::whereNotNull('id_valora_mas')
            ->whereIn('id_valora_mas', $idsQueFuncionan)
            ->whereIn('id_valora_mas', $permittedIds)
            ->get();

        $fechaInicio = now()->startOfMonth()->toDateString();
        $fechaFin = now()->toDateString();

        return view('resumen-ejecutivo.index', compact('fechaInicio', 'fechaFin', 'sucursales', 'regionales', 'regionalUserId'));
    }


    public function data(Request $request)
    {
        $fechaInicio = $request->input('fecha_inicio', now()->startOfMonth()->toDateString()) . ' 00:00:00';
        $fechaFin = $request->input('fecha_fin', now()->toDateString()) . ' 23:59:59';

        $fechaFinSiguiente = $fechaFin;

        $regionalUserId = $request->input('regional_user_id');
        // MODIFICACIÓN: IDs de sucursales que existen y permitidas
        $idsQueFuncionan = PowerBIPermissionService::getActiveSvmDbIds();
        $permittedIds = PowerBIPermissionService::getPermittedSucursalIds(null, $regionalUserId);

        $sucursales = Sucursal::whereNotNull('id_valora_mas')
            ->whereIn('id_valora_mas', $idsQueFuncionan)
            ->whereIn('id_valora_mas', $permittedIds)
            ->get();

        $sucursalId = $request->input('sucursal_id');

        if ($sucursalId && in_array((int) $sucursalId, $idsQueFuncionan)) {
            $sucursalesSeleccionadas = $sucursales->where('id_valora_mas', $sucursalId);
        } else {
            $sucursalesSeleccionadas = $sucursales;
        }

        // Rango para la línea de tiempo (últimos 6 meses por defecto o el rango seleccionado si es mayor)
        $startTimeline = \Carbon\Carbon::parse($fechaInicio)->startOfMonth();
        $endTimeline = \Carbon\Carbon::parse($fechaFin)->endOfMonth();
        $diffInMonths = $startTimeline->diffInMonths($endTimeline) + 1;
        if ($diffInMonths < 3) {
            // Mostrar últimos 6 meses
            $startTimeline = $endTimeline->copy()->subMonths(5)->startOfMonth();
        }
        $startTimelineStr = $startTimeline->toDateString() . ' 00:00:00';
        $endTimelineStr = $endTimeline->toDateString() . ' 23:59:59';

        // Generar lista de meses en formato Y-m
        $mesesTimeline = [];
        $tempDate = $startTimeline->copy();
        while ($tempDate <= $endTimeline && count($mesesTimeline) < 12) {
            $mesesTimeline[] = $tempDate->format('Y-m');
            $tempDate->addMonth();
        }

        // Estructura para acumular la tendencia global de meses
        $globalTimelineData = [];
        foreach ($mesesTimeline as $m) {
            $globalTimelineData[$m] = [
                'ingresos' => 0,
                'egresos' => 0
            ];
        }

        $baseConfig = Config::get('database.connections.mysql');

        // Variables Globales
        $totalIngresos = 0;
        $totalIngresosVentasIntereses = 0;
        $totalEgresos = 0;
        $totalGastosOperativos = 0;

        // Inventario
        $inventarioPisoVentaTotal = 0;
        $inventarioApartadosTotal = 0;
        $inventarioCreditoTotal = 0;
        $inventarioPisoPrestamoTotal = 0;
        $inventarioVarios = 0;
        $inventarioOro = 0;
        $invOro = 0;
        $invPlata = 0;
        $invVarios = 0;
        $invAutos = 0;

        // Cartera de empeño
        $carteraVigente = 0;
        $carteraVencida = 0;

        // Ventas por categoría
        $ventasVarios = 0;
        $ventasOro = 0;
        $ventasRemate = 0;
        $ventasPlata = 0;
        $ventasAutos = 0;
        $ventasDirectasAvance = 0;
        $apartadosLiquidadosAvance = 0;

        // Empeños por categoría
        $empenosVarios = 0;
        $empenosOro = 0;
        $empenosPlata = 0;
        $empenosAutos = 0;

        $empenosData = ['contratos' => 0, 'prestamo' => 0];

        // Variables para transacciones
        $totalTransaccionesVentas = 0;
        $totalContratosApartados = 0;

        // Variables para cada tipo de ingreso
        $utilidadVentaGlobal = 0;
        $interesesGlobal = 0;
        $desempenosGlobal = 0;
        $ventasGlobal = 0;
        $apartadosLiquidadosGlobal = 0;
        $abonoApartadoGlobal = 0;
        $abonoCapitalGlobal = 0;
        $engancheCreditoGlobal = 0;
        $abonoCreditoGlobal = 0;
        $liquidacionCreditoGlobal = 0;
        $certificadoConfianzaGlobal = 0;
        $utilidadCreditosGlobal = 0;

        // Para calcular utilidad neta
        $ventasTotalesGlobal = 0;
        $prestamoVentasGlobal = 0;

        // Variables para costos y gastos
        $costoVentasGlobal = 0;
        $fundicionGlobal = 0;
        $fundicionRegistrosGlobal = 0;

        // Balance General y Flujo de Efectivo
        $balanceGeneral = [
            'activo_total' => 0,
            'pasivo_total' => 0,
            'capital_total' => 0,
            'efectivo_inicial' => 0,
            'efectivo_final' => 0,
            'flujo_neto' => 0
        ];

        // Metas por sucursal
        $metasSucursales = $this->getMetasSucursales();

        $branchKPIs = [];

        foreach ($sucursalesSeleccionadas as $sucursal) {
            $dbName = 'sistema_prendario_' . $sucursal->id_valora_mas;
            $connectionName = 'dynamic_kpi_' . $sucursal->id_valora_mas;

            $b_ingresos = 0;
            $b_ingresosVentasIntereses = 0;
            $b_egresos = 0;
            $b_utilidadBruta = 0;
            $b_utilidadNeta = 0;
            $b_invTotal = 0;

            $b_utilidadVenta = 0;
            $b_intereses = 0;
            $b_desempenos = 0;
            $b_ventas = 0;
            $b_prestamoVentas = 0;
            $b_apartadosLiquidados = 0;
            $b_abonoApartado = 0;
            $b_abonoCapital = 0;
            $b_engancheCredito = 0;
            $b_abonoCredito = 0;
            $b_liquidacionCredito = 0;
            $b_certificadoConfianza = 0;
            $b_utilidadCreditos = 0;

            $b_transaccionesVentas = 0;
            $b_contratosApartados = 0;
            $b_costoVentas = 0;
            $b_fundicion = 0;
            $b_fundicionRegistros = 0;

            $b_carteraVigente = 0;
            $b_carteraVencida = 0;

            $b_ventasVarios = 0;
            $b_ventasOro = 0;
            $b_ventasRemate = 0;
            $b_ventasPlata = 0;
            $b_ventasAutos = 0;
            $b_ventasDirectasAvance = 0;
            $b_apartadosLiquidadosAvance = 0;

            try {
                if ($baseConfig) {
                    $config = $baseConfig;
                    $config['database'] = $dbName;
                    Config::set("database.connections.{$connectionName}", $config);
                    DB::purge($connectionName);

                    // Timeline chart
                    // Estructura final del gráfico de tendencia mensual (Timeline)
                    $timelineLabels = [];
                    $timelineIngresos = [];
                    $timelineUtilidades = [];
                    $timelineFlujo = [];

                    $mesesNombres = [
                        1 => 'Ene',
                        2 => 'Feb',
                        3 => 'Mar',
                        4 => 'Abr',
                        5 => 'May',
                        6 => 'Jun',
                        7 => 'Jul',
                        8 => 'Ago',
                        9 => 'Sep',
                        10 => 'Oct',
                        11 => 'Nov',
                        12 => 'Dic'
                    ];

                    foreach ($mesesTimeline as $m) {
                        $parts = explode('-', $m);
                        $yearShort = substr($parts[0], 2);
                        $monthName = $mesesNombres[(int) $parts[1]];
                        $timelineLabels[] = "{$monthName} {$yearShort}";

                        $ing = $globalTimelineData[$m]['ingresos'];
                        $egr = $globalTimelineData[$m]['egresos'];
                        $util = $ing - $egr; // Utilidad Neta / Flujo Neto

                        $timelineIngresos[] = $ing;
                        $timelineUtilidades[] = $util;
                        $timelineFlujo[] = $util;
                    }

                    $chartTimeline = [
                        'labels' => $timelineLabels,
                        'ingresos' => $timelineIngresos,
                        'utilidades' => $timelineUtilidades,
                        'flujo' => $timelineFlujo
                    ];
                } else {
                    throw new \Exception("Base MySQL configuration not found.");
                }

                // ============================================
                // 1. GASTOS (Egresos)
                // ============================================
                $gastosResult = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(
                        CASE 
                            WHEN gas.cod_estatus = 5 THEN 0 
                            ELSE gas.solicitado 
                        END
                    ), 0) AS TotalGastos
                    FROM gastos gas
                    INNER JOIN movimientos mov ON gas.cod_movimiento = mov.cod_movimiento
                    WHERE gas.activo = 1
                    AND gas.f_solicitado BETWEEN :fechaDel AND :fechaAlSig
                ", [':fechaDel' => $fechaInicio, ':fechaAlSig' => $fechaFinSiguiente]);

                $b_egresos = (float) ($gastosResult->TotalGastos ?? 0);

                // ============================================
                // 2. VENTAS (movimientos 5 y 6)
                // ============================================
                $ventasResult = DB::connection($connectionName)->selectOne("
                   SELECT 
                        COALESCE(SUM(mo.monto10), 0) AS total_ventas, 
                        COUNT(DISTINCT mo.cod_movimiento) AS total_transacciones
                    FROM movimientos mo
                    INNER JOIN ventas ve ON ve.cod_movimiento = mo.cod_movimiento  
                    WHERE mo.cod_estatus = 2 
                    AND mo.cod_tipo_movimiento IN (5, 6)
                    AND mo.f_alta BETWEEN :fechaDel AND :fechaAlSig
                ", [':fechaDel' => $fechaInicio, ':fechaAlSig' => $fechaFinSiguiente]);

                $b_ventas = (float) ($ventasResult->total_ventas ?? 0);
                $b_transaccionesVentas = (int) ($ventasResult->total_transacciones ?? 0);

                // ============================================
                // 3. LIQUIDACION DE APARTADOS (movimiento 12)
                // ============================================
                $apartadosLiquidadosResult = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(mo.monto10), 0) AS total_apartados_liquidados
                    FROM apartado_pagos apg 
                    INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado 
                    INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento
                    WHERE apg.f_cancela IS NULL 
                      AND mo.cod_tipo_movimiento = 12
                      AND apg.f_pago BETWEEN :fechaDel AND :fechaAlSig
                ", [':fechaDel' => $fechaInicio, ':fechaAlSig' => $fechaFinSiguiente]);

                $b_apartadosLiquidados = (float) ($apartadosLiquidadosResult->total_apartados_liquidados ?? 0);

                // Contar contratos de apartados liquidados
                $contratosApartadosResult = DB::connection($connectionName)->selectOne("
                    SELECT COUNT(DISTINCT ap.cod_apartado) AS total_contratos
                    FROM apartado_pagos apg
                    INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado
                    INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento
                    WHERE apg.f_cancela IS NULL 
                      AND mo.cod_tipo_movimiento = 12 
                      AND apg.f_pago BETWEEN :fechaDel AND :fechaAlSig
                ", [':fechaDel' => $fechaInicio, ':fechaAlSig' => $fechaFinSiguiente]);

                $b_contratosApartados = (int) ($contratosApartadosResult->total_contratos ?? 0);

                // ============================================
                // 4. ABONO APARTADO (movimiento 8)
                // ============================================
                $abonoApartadoResult = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(mo.monto10), 0) AS total_abono_apartado
                    FROM apartado_pagos apg 
                    INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado 
                    INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento
                    WHERE apg.f_cancela IS NULL 
                      AND mo.cod_tipo_movimiento = 8
                      AND apg.f_pago BETWEEN :fechaDel AND :fechaAlSig
                ", [':fechaDel' => $fechaInicio, ':fechaAlSig' => $fechaFinSiguiente]);

                $b_abonoApartado = (float) ($abonoApartadoResult->total_abono_apartado ?? 0);

                // ============================================
                // 5. ABONO A CAPITAL PENDIENTE
                // ============================================
                $abonoCapitalResult = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(abono_capital), 0) AS total_abono_capital
                    FROM (
                        SELECT 
                            con.contrato,
                            COALESCE((SELECT abono FROM contratos WHERE cod_contrato = con.cod_anterior ORDER BY f_contrato DESC LIMIT 1), 0) AS abono_capital
                        FROM movimientos mo
                        INNER JOIN contratos con ON con.cod_contrato   = mo.cod_contrato
                        LEFT  JOIN alhajas al   ON al.cod_contrato     = con.cod_seguimiento AND con.cod_tipo_prenda = 1 AND al.id = 1
                        LEFT  JOIN autos   au   ON au.cod_contrato     = con.cod_seguimiento AND con.cod_tipo_prenda = 2 AND au.id = 1
                        LEFT  JOIN varios  va   ON va.cod_contrato     = con.cod_seguimiento AND con.cod_tipo_prenda = 3 AND va.id = 1
                        WHERE con.f_cancelacion IS NULL
                          AND mo.cod_tipo_movimiento = 3
                          AND mo.f_cancela IS NULL
                          AND mo.f_alta BETWEEN :fIni AND :fFin
                    ) AS t
                    WHERE abono_capital > 0
                ", [':fIni' => $fechaInicio, ':fFin' => $fechaFinSiguiente]);

                $b_abonoCapital = (float) ($abonoCapitalResult->total_abono_capital ?? 0);

                // ============================================
                // 6. INTERESES (CÁLCULO CORREGIDO)
                // ============================================
                $interesesResult = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(
                        CASE 
                            WHEN mo.cod_tipo_movimiento = 2 THEN IF(mo.monto10 < 20, 20.0, mo.monto10)
                            WHEN mo.cod_tipo_movimiento = 4 THEN mo.monto10 - con.prestamo
                            WHEN mo.cod_tipo_movimiento = 3 THEN mo.monto10 - COALESCE((SELECT abono FROM contratos WHERE cod_contrato = con.cod_anterior), 0)
                            ELSE 0 
                        END
                    ), 0) AS total_intereses
                    FROM movimientos mo 
                    INNER JOIN contratos con ON con.cod_contrato = mo.cod_contrato
                    WHERE con.f_cancelacion IS NULL AND con.cod_tipo_prenda IN (1, 2, 3)
                    AND mo.f_alta BETWEEN :fechaDel AND :fechaAlSig
                    AND mo.cod_tipo_movimiento IN (2, 3, 4)
                ", [
                    ':fechaDel' => $fechaInicio,
                    ':fechaAlSig' => $fechaFinSiguiente
                ]);

                $b_intereses = (float) ($interesesResult->total_intereses ?? 0);

                // ============================================
                // 7. DESEMPEÑO
                // ============================================
                $desempenosResult = DB::connection($connectionName)->selectOne("
                    SELECT 
                        COUNT(DISTINCT contrato) AS total_registros,
                        COALESCE(SUM(prestamo_desempenio), 0) AS suma_prestamos
                    FROM (
                        SELECT 
                            con.contrato,
                            COALESCE(CASE
                                WHEN con.cod_tipo_prenda = 1 THEN al.prestamo
                                WHEN con.cod_tipo_prenda = 2 THEN au.prestamo
                                WHEN con.cod_tipo_prenda = 3 THEN va.prestamo
                            END, 0) AS prestamo_desempenio
                        FROM movimientos mo
                        INNER JOIN contratos con ON con.cod_contrato   = mo.cod_contrato
                        LEFT  JOIN alhajas al   ON al.cod_contrato     = con.cod_seguimiento AND con.cod_tipo_prenda = 1
                        LEFT  JOIN autos   au   ON au.cod_contrato     = con.cod_seguimiento AND con.cod_tipo_prenda = 2
                        LEFT  JOIN varios  va   ON va.cod_contrato     = con.cod_seguimiento AND con.cod_tipo_prenda = 3
                        WHERE con.f_cancelacion IS NULL
                          AND mo.cod_tipo_movimiento = 4
                          AND mo.f_cancela IS NULL
                          AND mo.f_alta BETWEEN :fIni AND :fFin
                    ) AS t
                    WHERE prestamo_desempenio > 0
                ", [':fIni' => $fechaInicio, ':fFin' => $fechaFinSiguiente]);

                $b_desempenos = (float) ($desempenosResult->suma_prestamos ?? 0);

                // ============================================
                // 8. ENGANCHE CREDITO
                // ============================================
                $engancheCreditoResult = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(mo.monto10), 0) AS total_enganche_credito
                    FROM movimientos mo
                    WHERE mo.cod_tipo_movimiento = 19
                      AND mo.f_cancela IS NULL
                      AND mo.cod_estatus IN (1, 2)
                      AND mo.f_alta BETWEEN :fechaDel AND :fechaAlSig
                ", [':fechaDel' => $fechaInicio, ':fechaAlSig' => $fechaFinSiguiente]);

                $b_engancheCredito = (float) ($engancheCreditoResult->total_enganche_credito ?? 0);

                // ============================================
                // 9. PAGO CREDITO
                // ============================================
                $abonoCreditoResult = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(mo.monto10), 0) AS total_abono_credito
                    FROM movimientos mo
                    WHERE mo.cod_tipo_movimiento IN (20)
                      AND mo.f_cancela IS NULL
                      AND mo.cod_estatus IN (1, 2)
                      AND mo.f_alta BETWEEN :fechaDel AND :fechaAlSig
                ", [':fechaDel' => $fechaInicio, ':fechaAlSig' => $fechaFinSiguiente]);

                $b_abonoCredito = (float) ($abonoCreditoResult->total_abono_credito ?? 0);

                // ============================================
                // 10. LIQUIDACION CREDITO
                // ============================================
                $liquidacionCreditoResult = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(mo.monto10), 0) AS total_liquidacion_credito
                    FROM movimientos mo
                    WHERE mo.cod_tipo_movimiento = 21
                      AND mo.f_cancela IS NULL
                      AND mo.cod_estatus IN (1, 2)
                      AND mo.f_alta BETWEEN :fechaDel AND :fechaAlSig
                ", [':fechaDel' => $fechaInicio, ':fechaAlSig' => $fechaFinSiguiente]);

                $b_liquidacionCredito = (float) ($liquidacionCreditoResult->total_liquidacion_credito ?? 0);

                // ============================================
                // 11. CERTIFICADO CONFIANZA
                // ============================================
                $certificadoConfianzaResult = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(ga.monto_garantia), 0) AS total_monto
                    FROM garantias ga
                    WHERE ga.f_alta BETWEEN :fechaDel AND :fechaAlSig
                      AND ga.f_cancelacion IS NULL
                      AND ga.cod_estatus <> 3
                ", [':fechaDel' => $fechaInicio, ':fechaAlSig' => $fechaFinSiguiente]);

                $b_certificadoConfianza = (float) ($certificadoConfianzaResult->total_monto ?? 0);

                // ============================================
                // 12. EMPEÑOS
                // ============================================
                $empenosTableroResult = DB::connection($connectionName)->select("
                    SELECT categoria, COUNT(DISTINCT contrato) AS contratos, SUM(avance) AS total_avance
                    FROM (
                        SELECT 
                            con.contrato,
                            CASE
                                WHEN con.cod_tipo_prenda = 2 THEN 'AUTOS'
                                WHEN con.cod_tipo_prenda = 1 AND al.kilataje BETWEEN 8   AND 26  THEN 'ORO'
                                WHEN con.cod_tipo_prenda = 1 AND al.kilataje BETWEEN 500 AND 999 THEN 'PLATA'
                                WHEN con.cod_tipo_prenda = 1 THEN 'ORO'
                                WHEN con.cod_tipo_prenda = 3 THEN 'MERCANCIA GENERAL'
                                ELSE 'MERCANCIA GENERAL'
                            END AS categoria,
                            COALESCE(
                                CASE
                                    WHEN con.cod_tipo_prenda = 1 THEN al.prestamo
                                    WHEN con.cod_tipo_prenda = 2 THEN au.prestamo
                                    WHEN con.cod_tipo_prenda = 3 THEN va.prestamo
                                END
                            , 0) AS avance
                        FROM movimientos mo
                        INNER JOIN contratos con ON con.cod_contrato = mo.cod_contrato
                        LEFT JOIN alhajas al ON al.cod_contrato = con.cod_seguimiento AND con.cod_tipo_prenda = 1
                        LEFT JOIN autos   au ON au.cod_contrato = con.cod_seguimiento AND con.cod_tipo_prenda = 2
                        LEFT JOIN varios  va ON va.cod_contrato = con.cod_seguimiento AND con.cod_tipo_prenda = 3
                        WHERE con.f_cancelacion IS NULL                             
                          AND mo.cod_tipo_movimiento = 1
                          AND mo.f_cancela IS NULL
                          AND mo.f_alta BETWEEN :fIni AND :fFin
                    ) AS t
                    WHERE avance > 0
                    GROUP BY categoria
                ", [':fIni' => $fechaInicio, ':fFin' => $fechaFinSiguiente]);

                $b_empenosContratos = 0;
                $b_empenosPrestamo = 0;
                $b_empenosOro = 0;
                $b_empenosPlata = 0;
                $b_empenosVarios = 0;
                $b_empenosAutos = 0;

                foreach ($empenosTableroResult as $row) {
                    $val = (float) $row->total_avance;
                    $cnt = (int) $row->contratos;
                    $b_empenosContratos += $cnt;
                    $b_empenosPrestamo += $val;

                    if ($row->categoria === 'ORO') {
                        $b_empenosOro += $val;
                    } elseif ($row->categoria === 'PLATA') {
                        $b_empenosPlata += $val;
                    } elseif ($row->categoria === 'AUTOS') {
                        $b_empenosAutos += $val;
                    } elseif ($row->categoria === 'MERCANCIA GENERAL') {
                        $b_empenosVarios += $val;
                    }
                }

                // ============================================
                // 12.1 FUNDICIÓN
                // ============================================
                $fundicionResult = DB::connection($connectionName)->selectOne("
                    SELECT 
                        COUNT(*) AS total_registros,
                        COALESCE(SUM(ar.prestamo), 0) AS total_prestamo
                    FROM salidas_inventario sal
                    INNER JOIN detalle_salida_inventario det 
                        ON sal.cod_salida = det.cod_salida
                    INNER JOIN motivo_salida ms 
                        ON sal.cod_motivo = ms.cod_motivo
                    INNER JOIN alhajas ar 
                        ON det.cod_prenda = ar.cod_alhaja
                    WHERE sal.cod_tipo_prenda = 1
                      AND ms.motivo = 'FUNDICION'
                      AND sal.f_salida >= :fechaDel
                      AND sal.f_salida < :fechaAlSig
                ", [
                    ':fechaDel' => $fechaInicio,
                    ':fechaAlSig' => $fechaFinSiguiente
                ]);
                $b_fundicion = (float) ($fundicionResult->total_prestamo ?? 0);
                $b_fundicionRegistros = (int) ($fundicionResult->total_registros ?? 0);

                // ============================================
                // 13. VENTAS POR CATEGORÍA (Tomado de Tablero de Control)
                // ============================================
                $ventasTableroResult = DB::connection($connectionName)->select("
                    SELECT tipo_venta, categoria, SUM(avance) AS total_avance
                    FROM (
                        -- Ventas Directas
                        SELECT 
                            'venta_directa' AS tipo_venta,
                            CASE
                                WHEN ve.cod_tipo_prenda = 1 AND al.kilataje BETWEEN 8  AND 26  THEN 'ORO'
                                WHEN ve.cod_tipo_prenda = 1 AND al.kilataje BETWEEN 500 AND 999 THEN 'PLATA'
                                WHEN ve.cod_tipo_prenda = 1 THEN 'ORO' -- fallback a oro
                                WHEN ve.cod_tipo_prenda = 2 THEN 'AUTOS'
                                WHEN ve.cod_tipo_prenda = 3 THEN 'MERCANCIA GENERAL'
                                ELSE 'MERCANCIA GENERAL'
                            END AS categoria,
                            CASE
                                WHEN ve.cod_tipo_prenda = 1 THEN COALESCE(al.prestamo, 0)
                                WHEN ve.cod_tipo_prenda = 2 THEN COALESCE(au.prestamo, 0)
                                WHEN ve.cod_tipo_prenda = 3 THEN COALESCE(va.prestamo, 0)
                                ELSE 0
                            END AS avance
                        FROM movimientos mo
                        INNER JOIN ventas ve ON ve.cod_movimiento = mo.cod_movimiento
                        INNER JOIN detalle_venta dv ON dv.cod_venta = ve.cod_venta
                        LEFT JOIN alhajas al ON al.cod_alhaja = dv.cod_prenda AND ve.cod_tipo_prenda = 1
                        LEFT JOIN autos   au ON au.cod_auto   = dv.cod_prenda AND ve.cod_tipo_prenda = 2
                        LEFT JOIN varios  va ON va.cod_varios = dv.cod_prenda AND ve.cod_tipo_prenda = 3
                        WHERE mo.f_alta BETWEEN :f1_1 AND :f2_1
                          AND mo.f_cancela IS NULL
                          AND mo.cod_tipo_movimiento IN (5, 6)

                        UNION ALL

                        -- Ventas Apartados Liquidados
                        SELECT 
                            'apartado_liquidado' AS tipo_venta,
                            CASE
                                WHEN ap.cod_tipo_prenda = 1 AND al.kilataje BETWEEN 8  AND 26  THEN 'ORO'
                                WHEN ap.cod_tipo_prenda = 1 AND al.kilataje BETWEEN 500 AND 999 THEN 'PLATA'
                                WHEN ap.cod_tipo_prenda = 1 THEN 'ORO' -- fallback a oro
                                WHEN ap.cod_tipo_prenda = 2 THEN 'AUTOS'
                                WHEN ap.cod_tipo_prenda = 3 THEN 'MERCANCIA GENERAL'
                                ELSE 'MERCANCIA GENERAL'
                            END AS categoria,
                            CASE
                                WHEN ap.cod_tipo_prenda = 1 THEN COALESCE(al.prestamo, 0)
                                WHEN ap.cod_tipo_prenda = 2 THEN COALESCE(au.prestamo, 0)
                                WHEN ap.cod_tipo_prenda = 3 THEN COALESCE(va.prestamo, 0)
                                ELSE 0
                            END AS avance
                        FROM apartado_pagos apg
                        INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado
                        INNER JOIN detalle_apartado da ON da.cod_apartado = ap.cod_apartado
                        INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento
                        LEFT JOIN alhajas al ON al.cod_alhaja = da.cod_prenda AND ap.cod_tipo_prenda = 1
                        LEFT JOIN autos   au ON au.cod_auto   = da.cod_prenda AND ap.cod_tipo_prenda = 2
                        LEFT JOIN varios  va ON va.cod_varios = da.cod_prenda AND ap.cod_tipo_prenda = 3
                        WHERE apg.f_cancela IS NULL
                          AND mo.cod_tipo_movimiento = 12
                          AND apg.f_pago BETWEEN :f1_2 AND :f2_2
                    ) AS t
                    GROUP BY tipo_venta, categoria
                ", [
                    'f1_1' => $fechaInicio,
                    'f2_1' => $fechaFinSiguiente,
                    'f1_2' => $fechaInicio,
                    'f2_2' => $fechaFinSiguiente,
                ]);

                foreach ($ventasTableroResult as $row) {
                    $val = (float) $row->total_avance;
                    if ($row->categoria === 'ORO') {
                        $b_ventasOro += $val;
                    } elseif ($row->categoria === 'PLATA') {
                        $b_ventasPlata += $val;
                    } elseif ($row->categoria === 'AUTOS') {
                        $b_ventasAutos += $val;
                    } elseif ($row->categoria === 'MERCANCIA GENERAL') {
                        $b_ventasVarios += $val;
                    }

                    if ($row->tipo_venta === 'venta_directa') {
                        $b_ventasDirectasAvance += $val;
                    } elseif ($row->tipo_venta === 'apartado_liquidado') {
                        $b_apartadosLiquidadosAvance += $val;
                    }
                }

                // ============================================
                // 14. INVENTARIO Y CARTERA
                // ============================================
                $inventarioResult = DB::connection($connectionName)->select("
                    SELECT
                        'Alhaja' AS Tipo,
                        CASE 
                            WHEN kilataje BETWEEN 500 AND 999 THEN 'Plata' 
                            WHEN kilataje BETWEEN 8 AND 26 THEN 'Oro' 
                            ELSE 'Varios' 
                        END AS CategoriaMetal,
                        cod_estatus_prenda,
                        COALESCE(SUM(prestamo), 0) as total_prestamo
                    FROM alhajas 
                    WHERE cod_estatus_prenda IN (1, 2, 9, 4, 12) 
                    GROUP BY CategoriaMetal, cod_estatus_prenda
                    
                    UNION ALL
                    
                    SELECT 
                        'Varios' AS Tipo, 
                        'Varios' AS CategoriaMetal, 
                        cod_estatus_prenda, 
                        COALESCE(SUM(prestamo), 0) as total_prestamo
                    FROM varios 
                    WHERE cod_estatus_prenda IN (1, 2, 9, 4, 12) 
                    GROUP BY cod_estatus_prenda
                    
                    UNION ALL
                    
                    SELECT 
                        'Auto' AS Tipo, 
                        'Auto' AS CategoriaMetal, 
                        cod_estatus_prenda, 
                        COALESCE(SUM(prestamo), 0) as total_prestamo
                    FROM autos 
                    WHERE cod_estatus_prenda IN (1, 2, 9, 4, 12) 
                    GROUP BY cod_estatus_prenda
                ");

                $b_invPisoVenta = 0;
                $b_invApartados = 0;
                $b_invCreditos = 0;

                foreach ($inventarioResult as $invRow) {
                    $monto = (float) $invRow->total_prestamo;
                    $b_invTotal += $monto;

                    if ($invRow->cod_estatus_prenda == 1) {
                        $b_carteraVigente += $monto;
                    } elseif ($invRow->cod_estatus_prenda == 2) {
                        $b_carteraVencida += $monto;
                    } elseif ($invRow->cod_estatus_prenda == 9) {
                        $b_invPisoVenta += $monto;
                        $inventarioPisoVentaTotal += $monto;
                        if ($invRow->CategoriaMetal === 'Oro') {
                            $inventarioOro += $monto;
                        }
                        if ($invRow->Tipo === 'Varios') {
                            $inventarioVarios += $monto;
                        }
                    } elseif ($invRow->cod_estatus_prenda == 4) {
                        $b_invApartados += $monto;
                        $inventarioApartadosTotal += $monto;
                    } elseif ($invRow->cod_estatus_prenda == 12) {
                        $b_invCreditos += $monto;
                        $inventarioCreditoTotal += $monto;
                    }

                    if ($invRow->CategoriaMetal === 'Oro') {
                        $invOro += $monto;
                    }
                    if ($invRow->CategoriaMetal === 'Plata')
                        $invPlata += $monto;
                    if ($invRow->Tipo === 'Varios')
                        $invVarios += $monto;
                    if ($invRow->Tipo === 'Auto')
                        $invAutos += $monto;
                }

                // Estimaciones (después de tener ventas reales)
                $b_ventasRemate = $b_ventas;

                // ============================================
                // 15. CÁLCULO DE VENTAS TOTALES (UNION ALL - REPLICANDO VENTASCONTROLLER)
                // ============================================
                $ventasDetalleQuery = "
                    SELECT ve.cod_tipo_prenda, pre.prenda, al.prestamo, dv.descuento, dv.venta10, 
                           mo.monto_efectivo, mo.monto_tarjeta, 'venta_directa' as origen
                    FROM detalle_venta dv 
                    INNER JOIN ventas ve ON ve.cod_venta = dv.cod_venta
                    INNER JOIN alhajas al ON al.cod_alhaja = dv.cod_prenda
                    INNER JOIN prendas pre ON pre.cod_prenda = al.cod_prenda
                    INNER JOIN movimientos mo ON mo.cod_movimiento = ve.cod_movimiento 
                    WHERE ve.f_cancela IS NULL AND ve.cod_tipo_prenda = 1 AND ve.f_venta BETWEEN ? AND ?
                    
                    UNION ALL
                    
                    SELECT ve.cod_tipo_prenda, pre.prenda, va.prestamo, dv.descuento, dv.venta10, 
                           mo.monto_efectivo, mo.monto_tarjeta, 'venta_directa' as origen
                    FROM detalle_venta dv 
                    INNER JOIN ventas ve ON ve.cod_venta = dv.cod_venta
                    INNER JOIN varios va ON va.cod_varios = dv.cod_prenda
                    INNER JOIN prendas pre ON pre.cod_prenda = va.cod_prenda
                    INNER JOIN movimientos mo ON mo.cod_movimiento = ve.cod_movimiento 
                    WHERE ve.f_cancela IS NULL AND ve.cod_tipo_prenda = 3 AND ve.f_venta BETWEEN ? AND ?
                    
                    UNION ALL
                    
                    SELECT ve.cod_tipo_prenda, pre.prenda, au.prestamo, dv.descuento, dv.venta10, 
                           mo.monto_efectivo, mo.monto_tarjeta, 'venta_directa' as origen
                    FROM detalle_venta dv 
                    INNER JOIN ventas ve ON ve.cod_venta = dv.cod_venta
                    INNER JOIN autos au ON au.cod_auto = dv.cod_prenda
                    INNER JOIN prendas pre ON pre.cod_prenda = au.cod_prenda
                    INNER JOIN movimientos mo ON mo.cod_movimiento = ve.cod_movimiento 
                    WHERE ve.f_cancela IS NULL AND ve.cod_tipo_prenda = 2 AND ve.f_venta BETWEEN ? AND ?
                    
                    UNION ALL   
                    
                    SELECT ap.cod_tipo_prenda, pre.prenda, al.prestamo, da.descuento, al.precio as venta10, 
                           mo.monto_efectivo, mo.monto_tarjeta, 'apartado_liquidado' as origen
                    FROM apartado_pagos apg 
                    INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado 
                    INNER JOIN detalle_apartado da ON da.cod_apartado = ap.cod_apartado
                    INNER JOIN alhajas al ON al.cod_alhaja = da.cod_prenda
                    INNER JOIN prendas pre ON pre.cod_prenda = al.cod_prenda
                    INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento 
                    WHERE mo.cod_tipo_movimiento = 12 AND apg.f_cancela IS NULL AND ap.cod_tipo_prenda = 1 AND apg.f_pago BETWEEN ? AND ?
                    
                    UNION ALL
                    
                    SELECT ap.cod_tipo_prenda, pre.prenda, au.prestamo, da.descuento, au.precio as venta10, 
                           mo.monto_efectivo, mo.monto_tarjeta, 'apartado_liquidado' as origen
                    FROM apartado_pagos apg 
                    INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado 
                    INNER JOIN detalle_apartado da ON da.cod_apartado = ap.cod_apartado
                    INNER JOIN autos au ON au.cod_auto = da.cod_prenda
                    INNER JOIN prendas pre ON pre.cod_prenda = au.cod_prenda
                    INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento 
                    WHERE mo.cod_tipo_movimiento = 12 AND apg.f_cancela IS NULL AND ap.cod_tipo_prenda = 2 AND apg.f_pago BETWEEN ? AND ?
                    
                    UNION ALL
                    
                    SELECT ap.cod_tipo_prenda, pre.prenda, va.prestamo, da.descuento, va.precio as venta10, 
                           mo.monto_efectivo, mo.monto_tarjeta, 'apartado_liquidado' as origen
                    FROM apartado_pagos apg 
                    INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado
                    INNER JOIN detalle_apartado da ON da.cod_apartado = ap.cod_apartado
                    INNER JOIN varios va ON va.cod_varios = da.cod_prenda
                    INNER JOIN prendas pre ON pre.cod_prenda = va.cod_prenda
                    INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento 
                    WHERE mo.cod_tipo_movimiento = 12 AND apg.f_cancela IS NULL AND ap.cod_tipo_prenda = 3 AND apg.f_pago BETWEEN ? AND ?
                    
                    UNION ALL
                    
                    SELECT mo.cod_tipo_prenda, pre.prenda, art.prestamo, 0 as descuento, op.monto_total as venta10, 
                           mo.monto_efectivo, mo.monto_tarjeta, 'credito_liquidado' as origen
                    FROM movimientos mo
                    INNER JOIN creditos op ON op.cod_credito = mo.cod_contrato
                    INNER JOIN varios art ON art.cod_varios = op.cod_varios
                    INNER JOIN prendas pre ON pre.cod_prenda = art.cod_prenda
                    WHERE mo.cod_estatus IN (1,2) AND mo.cod_tipo_movimiento = 21 AND mo.f_alta BETWEEN ? AND ?
                ";

                $ventasRegistros = DB::connection($connectionName)->select($ventasDetalleQuery, [
                    $fechaInicio,
                    $fechaFinSiguiente,
                    $fechaInicio,
                    $fechaFinSiguiente,
                    $fechaInicio,
                    $fechaFinSiguiente,
                    $fechaInicio,
                    $fechaFinSiguiente,
                    $fechaInicio,
                    $fechaFinSiguiente,
                    $fechaInicio,
                    $fechaFinSiguiente,
                    $fechaInicio,
                    $fechaFinSiguiente
                ]);

                $b_ventasTotales = 0;
                $b_prestamoVentasTotal = 0;
                $b_utilidadVenta = 0;
                $b_costoVentasCalc = 0;

                foreach ($ventasRegistros as $registro) {
                    $vtaReal = (float) $registro->venta10;
                    $prestamo = (float) $registro->prestamo;
                    $utilidadItem = $vtaReal - $prestamo;

                    $b_ventasTotales += $vtaReal;
                    $b_prestamoVentasTotal += $prestamo;
                    $b_utilidadVenta += $utilidadItem;
                    $b_costoVentasCalc += $prestamo;
                }

                // Sobrescribir ventas totales con el cálculo de avance (prestamos) del Tablero de Control
                $b_ventasTotales = $b_ventasOro + $b_ventasPlata + $b_ventasAutos + $b_ventasVarios;

                // ============================================
                // 15.2 UTILIDAD DE CRÉDITO (CORREGIDO)
                // ============================================
                $utilidadCreditosResult = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(op.monto_total - cap.prestamo), 0) AS total_utilidad_creditos
                    FROM movimientos mo
                    INNER JOIN creditos op ON op.cod_credito = mo.cod_contrato
                    INNER JOIN varios cap ON cap.cod_varios = op.cod_varios
                    WHERE mo.cod_tipo_movimiento = 21
                    AND mo.f_cancela IS NULL
                    AND mo.cod_estatus IN (1, 2)
                    AND mo.f_alta BETWEEN :fechaDel AND :fechaAlSig
                ", [
                    ':fechaDel' => $fechaInicio,
                    ':fechaAlSig' => $fechaFinSiguiente
                ]);
                $b_utilidadCreditos = (float) ($utilidadCreditosResult->total_utilidad_creditos ?? 0);

                // ============================================
                // 16. INGRESOS TOTALES (CORREGIDO)
                // ============================================
                $b_ingresos = $b_ventas + $b_apartadosLiquidados + $b_abonoApartado + $b_abonoCapital +
                    $b_intereses + $b_desempenos + $b_engancheCredito + $b_abonoCredito +
                    $b_liquidacionCredito + $b_certificadoConfianza;

                $b_ingresosVentasIntereses = $b_ventasTotales + $b_intereses;

                // ============================================
                // 17. UTILIDAD BRUTA (FÓRMULA ACTUALIZADA)
                // ============================================
                $b_utilidadBruta = $b_utilidadVenta + $b_intereses + $b_utilidadCreditos + $b_certificadoConfianza;

                if ($b_utilidadBruta < 0 && $b_ingresos > 0) {
                    Log::warning("UTILIDAD BRUTA NEGATIVA DETECTADA en {$sucursal->nombre}", [
                        'ingresos' => $b_ingresos,
                        'utilidad_bruta' => $b_utilidadBruta,
                        'intereses' => $b_intereses,
                        'utilidad_venta' => $b_utilidadVenta,
                        'ventas_totales' => $b_ventasTotales,
                        'prestamo_ventas_total' => $b_prestamoVentasTotal,
                        'costo_ventas' => $b_costoVentasCalc
                    ]);
                }

                // ============================================
                // 18. UTILIDAD NETA Y EGRESOS TOTALES
                // ============================================
                $b_egresos_totales = $b_egresos + $b_empenosPrestamo;
                $b_utilidadNeta = $b_ingresos - $b_egresos_totales;

                // ============================================
                // 19. BALANCE GENERAL
                // ============================================
                $balanceResult = DB::connection($connectionName)->selectOne("
                    SELECT
                        (SELECT COALESCE(SUM(prestamo), 0) FROM alhajas WHERE activo = 1) +
                        (SELECT COALESCE(SUM(prestamo), 0) FROM autos WHERE activo = 1) +
                        (SELECT COALESCE(SUM(prestamo), 0) FROM varios WHERE activo = 1) as activo_total,
                        COALESCE(SUM(gas.solicitado), 0) as pasivo_total
                    FROM gastos gas
                    WHERE gas.activo = 1 AND gas.cod_estatus = 2
                ");

                $balanceGeneral['activo_total'] += (float) ($balanceResult->activo_total ?? 0);
                $balanceGeneral['pasivo_total'] += (float) ($balanceResult->pasivo_total ?? 0);
                $balanceGeneral['capital_total'] = $balanceGeneral['activo_total'] - $balanceGeneral['pasivo_total'];

                $balanceGeneral['efectivo_inicial'] += 100000;
                $balanceGeneral['efectivo_final'] = $balanceGeneral['efectivo_inicial'] + $b_ingresos - $b_egresos_totales;
                $balanceGeneral['flujo_neto'] = $b_ingresos - $b_egresos_totales;

                // ============================================
                // 20. ACUMULAR GLOBALES
                // ============================================
                $totalIngresos += $b_ingresos;
                $totalIngresosVentasIntereses += $b_ingresosVentasIntereses;
                $totalEgresos += $b_egresos_totales;
                $totalGastosOperativos += $b_egresos;

                $empenosData['contratos'] += $b_empenosContratos;
                $empenosData['prestamo'] += $b_empenosPrestamo;

                $empenosVarios += $b_empenosVarios;
                $empenosOro += $b_empenosOro;
                $empenosPlata += $b_empenosPlata;
                $empenosAutos += $b_empenosAutos;

                $carteraVigente += $b_carteraVigente;
                $carteraVencida += $b_carteraVencida;

                $ventasVarios += $b_ventasVarios;
                $ventasOro += $b_ventasOro;
                $ventasRemate += $b_ventasRemate;
                $ventasPlata += $b_ventasPlata;
                $ventasAutos += $b_ventasAutos;
                $ventasDirectasAvance += $b_ventasDirectasAvance;
                $apartadosLiquidadosAvance += $b_apartadosLiquidadosAvance;

                $totalTransaccionesVentas += $b_transaccionesVentas;
                $totalContratosApartados += $b_contratosApartados;

                $utilidadVentaGlobal += $b_utilidadVenta;
                $interesesGlobal += $b_intereses;
                $desempenosGlobal += $b_desempenos;
                $ventasGlobal += $b_ventas;
                $apartadosLiquidadosGlobal += $b_apartadosLiquidados;
                $abonoApartadoGlobal += $b_abonoApartado;
                $abonoCapitalGlobal += $b_abonoCapital;
                $engancheCreditoGlobal += $b_engancheCredito;
                $abonoCreditoGlobal += $b_abonoCredito;
                $liquidacionCreditoGlobal += $b_liquidacionCredito;
                $certificadoConfianzaGlobal += $b_certificadoConfianza;
                $utilidadCreditosGlobal += $b_utilidadCreditos;

                $ventasTotalesGlobal += $b_ventasTotales;
                $prestamoVentasGlobal += $b_prestamoVentasTotal;
                $costoVentasGlobal += $b_costoVentasCalc;
                $fundicionGlobal += $b_fundicion;
                $fundicionRegistrosGlobal += $b_fundicionRegistros;

                // ============================================
                // 21. METAS Y SEMÁFORO
                // ============================================
                $meta = $metasSucursales[$sucursal->id_valora_mas] ?? [
                    'meta_ingresos' => 1000000,
                    'meta_ventas' => 800000,
                    'meta_utilidad' => 200000
                ];

                $cumplimientoIngresos = $b_ingresos > 0 ? ($b_ingresos / $meta['meta_ingresos']) * 100 : 0;

                if ($cumplimientoIngresos >= 90) {
                    $semaforo = 'verde';
                } elseif ($cumplimientoIngresos >= 70) {
                    $semaforo = 'amarillo';
                } else {
                    $semaforo = 'rojo';
                }

                $sumaInventariosSucursal = ($b_carteraVigente + $b_carteraVencida) + $b_invPisoVenta + $b_invCreditos + $b_invApartados;
                $margenBruto = $sumaInventariosSucursal > 0 ? ($b_utilidadBruta / $sumaInventariosSucursal) * 100 : 0;

                // ============================================
                // 22. KPI POR SUCURSAL
                // ============================================
                $branchKPIs[$sucursal->nombre] = [
                    'id' => $sucursal->id_valora_mas,
                    'ingresos' => $b_ingresos,
                    'ingresos_ventas_intereses' => $b_ingresosVentasIntereses,
                    'gastos' => $b_egresos_totales,
                    'utilidad_bruta' => $b_utilidadBruta,
                    'utilidad_neta' => $b_utilidadNeta,
                    'margen_bruto_pct' => round($margenBruto, 2),
                    'inventario_total' => $b_invTotal,
                    'inventario_varios' => $inventarioVarios,
                    'inventario_oro' => $inventarioOro,
                    'cartera_vigente' => $b_carteraVigente,
                    'cartera_vencida' => $b_carteraVencida,
                    'ventas_varios' => $b_ventasVarios,
                    'ventas_oro' => $b_ventasOro,
                    'ventas_remate' => $b_ventasRemate,
                    'semaforo' => $semaforo,
                    'cumplimiento' => round($cumplimientoIngresos, 1),
                    'meta_ingresos' => $meta['meta_ingresos'],
                    'detalle' => [
                        'utilidad_venta' => $b_utilidadVenta,
                        'intereses' => $b_intereses,
                        'desempenos' => $b_desempenos,
                        'ventas' => $b_ventas,
                        'apartados_liquidados' => $b_apartadosLiquidados,
                        'abono_apartado' => $b_abonoApartado,
                        'abono_capital' => $b_abonoCapital,
                        'enganche_credito' => $b_engancheCredito,
                        'abono_credito' => $b_abonoCredito,
                        'liquidacion_credito' => $b_liquidacionCredito,
                        'certificado_confianza' => $b_certificadoConfianza,
                        'utilidad_creditos' => $b_utilidadCreditos,
                        'ventas_totales' => $b_ventasTotales,
                        'ventas_directas_avance' => $b_ventasDirectasAvance,
                        'apartados_liquidados_avance' => $b_apartadosLiquidadosAvance,
                        'prestamo_ventas' => $b_prestamoVentasTotal,
                        'costo_ventas' => $b_costoVentasCalc,
                        'transacciones_ventas' => $b_transaccionesVentas,
                        'contratos_apartados' => $b_contratosApartados,
                        'fundicion' => $b_fundicion,
                        'fundicion_registros' => $b_fundicionRegistros,
                    ]
                ];

                // ============================================
                // LÍNEA DE TIEMPO MENSUAL (HISTÓRICO)
                // ============================================
                $tGastos = DB::connection($connectionName)->select("
                    SELECT 
                        YEAR(gas.f_solicitado) as anio,
                        MONTH(gas.f_solicitado) as mes,
                        SUM(CASE WHEN gas.cod_estatus = 5 THEN 0 ELSE gas.solicitado END) as total
                    FROM gastos gas
                    WHERE gas.activo = 1
                      AND gas.f_solicitado BETWEEN ? AND ?
                    GROUP BY YEAR(gas.f_solicitado), MONTH(gas.f_solicitado)
                ", [$startTimelineStr, $endTimelineStr]);

                $tVentas = DB::connection($connectionName)->select("
                   SELECT 
                        YEAR(mo.f_alta) as anio,
                        MONTH(mo.f_alta) as mes,
                        SUM(mo.monto10) as total
                    FROM movimientos mo
                    INNER JOIN ventas ve ON ve.cod_movimiento = mo.cod_movimiento  
                    WHERE mo.cod_estatus = 2 
                      AND mo.cod_tipo_movimiento IN (5, 6)
                      AND mo.f_alta BETWEEN ? AND ?
                    GROUP BY YEAR(mo.f_alta), MONTH(mo.f_alta)
                ", [$startTimelineStr, $endTimelineStr]);

                $tApartadosLiquidados = DB::connection($connectionName)->select("
                    SELECT 
                        YEAR(apg.f_pago) as anio,
                        MONTH(apg.f_pago) as mes,
                        SUM(mo.monto10) as total
                    FROM apartado_pagos apg 
                    INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado 
                    INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento
                    WHERE apg.f_cancela IS NULL 
                      AND mo.cod_tipo_movimiento = 12
                      AND apg.f_pago BETWEEN ? AND ?
                    GROUP BY YEAR(apg.f_pago), MONTH(apg.f_pago)
                ", [$startTimelineStr, $endTimelineStr]);

                $tAbonoApartado = DB::connection($connectionName)->select("
                    SELECT 
                        YEAR(apg.f_pago) as anio,
                        MONTH(apg.f_pago) as mes,
                        SUM(mo.monto10) as total
                    FROM apartado_pagos apg 
                    INNER JOIN apartados ap ON ap.cod_apartado = apg.cod_apartado 
                    INNER JOIN movimientos mo ON mo.cod_movimiento = apg.cod_movimiento
                    WHERE apg.f_cancela IS NULL 
                      AND mo.cod_tipo_movimiento = 8
                      AND apg.f_pago BETWEEN ? AND ?
                    GROUP BY YEAR(apg.f_pago), MONTH(apg.f_pago)
                ", [$startTimelineStr, $endTimelineStr]);

                $tAbonoCapital = DB::connection($connectionName)->select("
                    SELECT 
                        YEAR(f_alta) as anio,
                        MONTH(f_alta) as mes,
                        SUM(abono_capital) as total
                    FROM (
                        SELECT 
                            mo.f_alta,
                            COALESCE((SELECT abono FROM contratos WHERE cod_contrato = con.cod_anterior ORDER BY f_contrato DESC LIMIT 1), 0) AS abono_capital
                        FROM movimientos mo
                        INNER JOIN contratos con ON con.cod_contrato = mo.cod_contrato
                        WHERE con.f_cancelacion IS NULL
                          AND mo.cod_tipo_movimiento = 3
                          AND mo.f_cancela IS NULL
                          AND mo.f_alta BETWEEN ? AND ?
                    ) AS t
                    WHERE abono_capital > 0
                    GROUP BY YEAR(f_alta), MONTH(f_alta)
                ", [$startTimelineStr, $endTimelineStr]);

                $tIntereses = DB::connection($connectionName)->select("
                    SELECT 
                        YEAR(mo.f_alta) as anio,
                        MONTH(mo.f_alta) as mes,
                        SUM(
                            CASE 
                                WHEN mo.cod_tipo_movimiento = 2 THEN IF(mo.monto10 < 20, 20.0, mo.monto10)
                                WHEN mo.cod_tipo_movimiento = 4 THEN mo.monto10 - con.prestamo
                                WHEN mo.cod_tipo_movimiento = 3 THEN mo.monto10 - COALESCE((SELECT abono FROM contratos WHERE cod_contrato = con.cod_anterior), 0)
                                ELSE 0 
                            END
                        ) AS total
                    FROM movimientos mo 
                    INNER JOIN contratos con ON con.cod_contrato = mo.cod_contrato
                    WHERE con.f_cancelacion IS NULL AND con.cod_tipo_prenda IN (1, 2, 3)
                      AND mo.f_alta BETWEEN ? AND ?
                      AND mo.cod_tipo_movimiento IN (2, 3, 4)
                    GROUP BY YEAR(mo.f_alta), MONTH(mo.f_alta)
                ", [$startTimelineStr, $endTimelineStr]);

                $tDesempenos = DB::connection($connectionName)->select("
                    SELECT 
                        YEAR(f_alta) as anio,
                        MONTH(f_alta) as mes,
                        SUM(prestamo_desempenio) AS total
                    FROM (
                        SELECT 
                            mo.f_alta,
                            COALESCE(CASE
                                WHEN con.cod_tipo_prenda = 1 THEN al.prestamo
                                WHEN con.cod_tipo_prenda = 2 THEN au.prestamo
                                WHEN con.cod_tipo_prenda = 3 THEN va.prestamo
                            END, 0) AS prestamo_desempenio
                        FROM movimientos mo
                        INNER JOIN contratos con ON con.cod_contrato   = mo.cod_contrato
                        LEFT  JOIN alhajas al   ON al.cod_contrato     = con.cod_seguimiento AND con.cod_tipo_prenda = 1
                        LEFT  JOIN autos   au   ON au.cod_contrato     = con.cod_seguimiento AND con.cod_tipo_prenda = 2
                        LEFT  JOIN varios  va   ON va.cod_contrato     = con.cod_seguimiento AND con.cod_tipo_prenda = 3
                        WHERE con.f_cancelacion IS NULL
                          AND mo.cod_tipo_movimiento = 4
                          AND mo.f_cancela IS NULL
                          AND mo.f_alta BETWEEN ? AND ?
                    ) AS t
                    WHERE prestamo_desempenio > 0
                    GROUP BY YEAR(f_alta), MONTH(f_alta)
                ", [$startTimelineStr, $endTimelineStr]);

                $tCreditos = DB::connection($connectionName)->select("
                    SELECT 
                        YEAR(mo.f_alta) as anio,
                        MONTH(mo.f_alta) as mes,
                        SUM(CASE WHEN mo.cod_tipo_movimiento = 19 THEN mo.monto10 ELSE 0 END) as total_enganche,
                        SUM(CASE WHEN mo.cod_tipo_movimiento = 20 THEN mo.monto10 ELSE 0 END) as total_abono,
                        SUM(CASE WHEN mo.cod_tipo_movimiento = 21 THEN mo.monto10 ELSE 0 END) as total_liquidacion
                    FROM movimientos mo
                    WHERE mo.cod_tipo_movimiento IN (19, 20, 21)
                      AND mo.f_cancela IS NULL
                      AND mo.cod_estatus IN (1, 2)
                      AND mo.f_alta BETWEEN ? AND ?
                    GROUP BY YEAR(mo.f_alta), MONTH(mo.f_alta)
                ", [$startTimelineStr, $endTimelineStr]);

                $tCertificados = DB::connection($connectionName)->select("
                    SELECT 
                        YEAR(ga.f_alta) as anio,
                        MONTH(ga.f_alta) as mes,
                        SUM(ga.monto_garantia) as total
                    FROM garantias ga
                    WHERE ga.f_alta BETWEEN ? AND ?
                      AND ga.f_cancelacion IS NULL
                      AND ga.cod_estatus <> 3
                    GROUP BY YEAR(ga.f_alta), MONTH(ga.f_alta)
                ", [$startTimelineStr, $endTimelineStr]);

                $tEmpenos = DB::connection($connectionName)->select("
                    SELECT 
                        YEAR(mo.f_alta) as anio,
                        MONTH(mo.f_alta) as mes,
                        SUM(con.prestamo) as total
                    FROM movimientos mo
                    INNER JOIN contratos con ON con.cod_contrato = mo.cod_contrato
                    WHERE con.f_cancelacion IS NULL
                      AND mo.cod_tipo_movimiento = 1
                      AND mo.f_cancela IS NULL
                      AND mo.f_alta BETWEEN ? AND ?
                    GROUP BY YEAR(mo.f_alta), MONTH(mo.f_alta)
                ", [$startTimelineStr, $endTimelineStr]);

                // Procesar e integrar a la matriz global
                $branchTimeline = [];
                foreach ($mesesTimeline as $m) {
                    $branchTimeline[$m] = [
                        'ingresos' => 0,
                        'egresos' => 0,
                    ];
                }

                foreach ($tGastos as $row) {
                    $key = sprintf("%04d-%02d", $row->anio, $row->mes);
                    if (isset($branchTimeline[$key])) {
                        $branchTimeline[$key]['egresos'] += (float) $row->total;
                    }
                }

                foreach ($tEmpenos as $row) {
                    $key = sprintf("%04d-%02d", $row->anio, $row->mes);
                    if (isset($branchTimeline[$key])) {
                        $branchTimeline[$key]['egresos'] += (float) $row->total;
                    }
                }

                foreach ($tVentas as $row) {
                    $key = sprintf("%04d-%02d", $row->anio, $row->mes);
                    if (isset($branchTimeline[$key])) {
                        $branchTimeline[$key]['ingresos'] += (float) $row->total;
                    }
                }

                foreach ($tApartadosLiquidados as $row) {
                    $key = sprintf("%04d-%02d", $row->anio, $row->mes);
                    if (isset($branchTimeline[$key])) {
                        $branchTimeline[$key]['ingresos'] += (float) $row->total;
                    }
                }

                foreach ($tAbonoApartado as $row) {
                    $key = sprintf("%04d-%02d", $row->anio, $row->mes);
                    if (isset($branchTimeline[$key])) {
                        $branchTimeline[$key]['ingresos'] += (float) $row->total;
                    }
                }

                foreach ($tAbonoCapital as $row) {
                    $key = sprintf("%04d-%02d", $row->anio, $row->mes);
                    if (isset($branchTimeline[$key])) {
                        $branchTimeline[$key]['ingresos'] += (float) $row->total;
                    }
                }

                foreach ($tIntereses as $row) {
                    $key = sprintf("%04d-%02d", $row->anio, $row->mes);
                    if (isset($branchTimeline[$key])) {
                        $branchTimeline[$key]['ingresos'] += (float) $row->total;
                    }
                }

                foreach ($tDesempenos as $row) {
                    $key = sprintf("%04d-%02d", $row->anio, $row->mes);
                    if (isset($branchTimeline[$key])) {
                        $branchTimeline[$key]['ingresos'] += (float) $row->total;
                    }
                }

                foreach ($tCreditos as $row) {
                    $key = sprintf("%04d-%02d", $row->anio, $row->mes);
                    if (isset($branchTimeline[$key])) {
                        $branchTimeline[$key]['ingresos'] += (float) $row->total_enganche + (float) $row->total_abono + (float) $row->total_liquidacion;
                    }
                }

                foreach ($tCertificados as $row) {
                    $key = sprintf("%04d-%02d", $row->anio, $row->mes);
                    if (isset($branchTimeline[$key])) {
                        $branchTimeline[$key]['ingresos'] += (float) $row->total;
                    }
                }

                foreach ($mesesTimeline as $m) {
                    $globalTimelineData[$m]['ingresos'] += $branchTimeline[$m]['ingresos'];
                    $globalTimelineData[$m]['egresos'] += $branchTimeline[$m]['egresos'];
                }


            } catch (\Exception $e) {
                Log::error("Error procesando sucursal {$sucursal->nombre} ({$dbName}): " . $e->getMessage());
                continue;
            }
        }

        // ============================================
        // 23. CÁLCULOS FINALES
        // ============================================
        $utilidadBruta = $utilidadVentaGlobal + $interesesGlobal + $utilidadCreditosGlobal + $certificadoConfianzaGlobal;
        $sumaInventariosGlobal = ($carteraVigente + $carteraVencida) + $inventarioPisoVentaTotal + $inventarioCreditoTotal + $inventarioApartadosTotal;
        $margenBrutoPorcentaje = $sumaInventariosGlobal > 0 ? round(($utilidadBruta / $sumaInventariosGlobal) * 100, 2) : 0;
        $utilidadOperativa = $utilidadBruta - $totalGastosOperativos;
        $utilidadNetaConsolidada = $totalIngresos - $totalEgresos;
        $margenNetoConsolidado = $totalIngresos > 0 ? round(($utilidadNetaConsolidada / $totalIngresos) * 100, 2) : 0;

        // ============================================
        // 24. GRÁFICOS
        // ============================================
        $chartFinanciero = [
            'labels' => ['Ingresos', 'Gastos Operativos', 'Utilidad Neta'],
            'data' => [$totalIngresos, $totalGastosOperativos, $utilidadNetaConsolidada]
        ];

        $chartUtilidades = [
            'labels' => ['Utilidad Bruta', 'Utilidad Operativa', 'Utilidad Neta'],
            'data' => [$utilidadBruta, $utilidadOperativa, $utilidadNetaConsolidada]
        ];

        $chartInventario = [
            'labels' => ['Oro', 'Plata', 'Varios', 'Autos'],
            'data' => [$invOro, $invPlata, $invVarios, $invAutos]
        ];

        $chartVentasCategoria = [
            'labels' => ['Oro', 'Plata', 'Varios', 'Autos', 'Remate'],
            'data' => [$ventasOro, $ventasPlata, $ventasVarios, $ventasAutos, $ventasRemate]
        ];

        $chartCartera = [
            'labels' => ['Vigente', 'Vencida'],
            'data' => [$carteraVigente, $carteraVencida]
        ];

        $chartSucursales = $this->prepareBranchChartData($branchKPIs);

        // ============================================
        // 25. RESPUESTA JSON
        // ============================================
        return response()->json([
            'totalIngresos' => $totalIngresos,
            'totalIngresosVentasIntereses' => $totalIngresosVentasIntereses,
            'totalEgresos' => $totalEgresos,
            'gastosOperativos' => $totalGastosOperativos,
            'utilidadBruta' => $utilidadBruta,
            'margenBrutoPorcentaje' => $margenBrutoPorcentaje,
            'utilidadOperativa' => $utilidadOperativa,
            'utilidadNetaConsolidada' => $utilidadNetaConsolidada,
            'margenNetoConsolidado' => $margenNetoConsolidado,
            'costoVentas' => $costoVentasGlobal,
            'fundicion' => $fundicionGlobal,
            'fundicionRegistros' => $fundicionRegistrosGlobal,
            'carteraVigente' => $carteraVigente,
            'carteraVencida' => $carteraVencida,
            'carteraTotal' => $carteraVigente + $carteraVencida,
            'tasaMora' => ($carteraVigente + $carteraVencida) > 0 ? round(($carteraVencida / ($carteraVigente + $carteraVencida)) * 100, 2) : 0,
            'inventarioPisoVentaTotal' => $inventarioPisoVentaTotal,
            'inventarioApartadosTotal' => $inventarioApartadosTotal,
            'inventarioCreditoTotal' => $inventarioCreditoTotal,
            'inventarioVarios' => $inventarioVarios,
            'inventarioOro' => $inventarioOro,
            'invOro' => $invOro,
            'invPlata' => $invPlata,
            'invVarios' => $invVarios,
            'invAutos' => $invAutos,
            'ventasVarios' => $ventasVarios,
            'ventasOro' => $ventasOro,
            'ventasRemate' => $ventasRemate,
            'ventasPlata' => $ventasPlata,
            'ventasAutos' => $ventasAutos,
            'ventasTotales' => $ventasTotalesGlobal,  // AHORA USA LA MISMA LÓGICA QUE VENTASCONTROLLER
            'ventasDirectasAvance' => $ventasDirectasAvance,
            'apartadosLiquidadosAvance' => $apartadosLiquidadosAvance,
            'empenosVarios' => $empenosVarios,
            'empenosOro' => $empenosOro,
            'empenosPlata' => $empenosPlata,
            'empenosAutos' => $empenosAutos,
            'balanceGeneral' => $balanceGeneral,
            'liquidez' => $balanceGeneral['pasivo_total'] > 0 ? round($balanceGeneral['activo_total'] / $balanceGeneral['pasivo_total'], 2) : 0,
            'rentabilidad' => $totalIngresos > 0 ? round(($utilidadNetaConsolidada / $totalIngresos) * 100, 2) : 0,
            'empenosData' => $empenosData,
            'transaccionesVentas' => $totalTransaccionesVentas,
            'contratosApartados' => $totalContratosApartados,
            'detalleIngresos' => [
                'utilidad_venta' => $utilidadVentaGlobal,
                'intereses' => $interesesGlobal,
                'desempenos' => $desempenosGlobal,
                'ventas' => $ventasGlobal,
                'apartados_liquidados' => $apartadosLiquidadosGlobal,
                'abono_apartado' => $abonoApartadoGlobal,
                'abono_capital' => $abonoCapitalGlobal,
                'enganche_credito' => $engancheCreditoGlobal,
                'abono_credito' => $abonoCreditoGlobal,
                'liquidacion_credito' => $liquidacionCreditoGlobal,
                'certificado_confianza' => $certificadoConfianzaGlobal,
                'utilidad_creditos' => $utilidadCreditosGlobal,
            ],
            'prestamoVentas' => $prestamoVentasGlobal,
            'branchKPIs' => $branchKPIs,
            'chartFinanciero' => $chartFinanciero,
            'chartUtilidades' => $chartUtilidades,
            'chartInventario' => $chartInventario,
            'chartVentasCategoria' => $chartVentasCategoria,
            'chartCartera' => $chartCartera,
            'chartSucursales' => $chartSucursales,
            'chartTimeline' => $chartTimeline
        ]);
    }

    private function prepareBranchChartData($branchKPIs)
    {
        $labels = array_keys($branchKPIs);
        $ingresos = [];
        $utilidades = [];
        $cumplimientos = [];
        $semaforos = [];
        $margenes = [];

        foreach ($branchKPIs as $kpi) {
            $ingresos[] = $kpi['ingresos'];
            $utilidades[] = $kpi['utilidad_neta'];
            $cumplimientos[] = $kpi['cumplimiento'] ?? 0;
            $semaforos[] = $kpi['semaforo'] ?? 'amarillo';
            $margenes[] = $kpi['margen_bruto_pct'] ?? 0;
        }

        return [
            'labels' => $labels,
            'ingresos' => $ingresos,
            'utilidades' => $utilidades,
            'cumplimientos' => $cumplimientos,
            'semaforos' => $semaforos,
            'margenes' => $margenes
        ];
    }

    private function getMetasSucursales()
    {
        return [
            2 => ['meta_ingresos' => 1500000, 'meta_ventas' => 1200000, 'meta_utilidad' => 300000],
            4 => ['meta_ingresos' => 1000000, 'meta_ventas' => 800000, 'meta_utilidad' => 200000],
            6 => ['meta_ingresos' => 1000000, 'meta_ventas' => 800000, 'meta_utilidad' => 200000],
            8 => ['meta_ingresos' => 1000000, 'meta_ventas' => 800000, 'meta_utilidad' => 200000],
            10 => ['meta_ingresos' => 1000000, 'meta_ventas' => 800000, 'meta_utilidad' => 200000],
            11 => ['meta_ingresos' => 500000, 'meta_ventas' => 400000, 'meta_utilidad' => 100000],
            13 => ['meta_ingresos' => 1000000, 'meta_ventas' => 800000, 'meta_utilidad' => 200000],
            15 => ['meta_ingresos' => 1000000, 'meta_ventas' => 800000, 'meta_utilidad' => 200000],
            16 => ['meta_ingresos' => 1000000, 'meta_ventas' => 800000, 'meta_utilidad' => 200000],
            17 => ['meta_ingresos' => 1000000, 'meta_ventas' => 800000, 'meta_utilidad' => 200000],
            18 => ['meta_ingresos' => 1000000, 'meta_ventas' => 800000, 'meta_utilidad' => 200000],
            19 => ['meta_ingresos' => 1000000, 'meta_ventas' => 800000, 'meta_utilidad' => 200000],
        ];
    }
}