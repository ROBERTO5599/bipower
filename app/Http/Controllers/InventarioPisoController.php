<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use App\Models\Sucursal;

use App\Services\PowerBIPermissionService;

class InventarioPisoController extends Controller
{
    public function index(Request $request)
    {
        $fechaInicio = now()->startOfMonth()->toDateString();
        $fechaFin = now()->toDateString();
        $regionales = PowerBIPermissionService::getRegionales();
        $regionalUserId = $request->input('regional_user_id');
        $sucursales = PowerBIPermissionService::getPermittedSucursales(null, $regionalUserId);

        return view('inventario-piso.index', compact('fechaInicio', 'fechaFin', 'sucursales', 'regionales', 'regionalUserId'));
    }

    public function data(Request $request)
    {
        $rawInicio = $request->input('fecha_inicio', now()->startOfMonth()->toDateString());
        $fechaInicio = (strlen($rawInicio) <= 10 ? $rawInicio . ' 00:00:00' : $rawInicio);

        $rawFin = $request->input('fecha_fin', now()->toDateString());
        $fechaFin = (strlen($rawFin) <= 10 ? $rawFin . ' 23:59:59' : $rawFin);

        $regionalUserId = $request->input('regional_user_id');
        $sucursales = PowerBIPermissionService::getPermittedSucursales(null, $regionalUserId);
        $sucursalId = $request->input('sucursal_id');

        $sucursalesSeleccionadas = $sucursalId
            ? $sucursales->filter(fn($s) => (string)$s->id_valora_mas === (string)$sucursalId)
            : $sucursales;

        $baseConfig = Config::get('database.connections.mysql');

        // ================= KPIs =================
        $valorTotalInventario = 0;
        $totalArticulosN = 0;
        $totalDias = 0;
        $ventasAcumuladas = 0;

        // Nuevos acumuladores para Flujo de Piso de Venta
        $globalInventarioInicial = 0;
        $globalDotaciones = 0;
        $globalDotacionesSourcing = 0;
        $globalDotacionesCompraDirecta = 0;
        $globalDepositaria = 0;
        $globalDevolucion = 0;
        $globalRemate = 0;
        $globalVentas = 0;
        $globalApartado = 0;
        $globalSalidas = 0;
        $globalTraspaso = 0;
        $globalRefExt = 0;

        $valorOro = 0;
        $valorVarios = 0;
        $valorAutos = 0;
        $countOro = 0;
        $countVarios = 0;
        $countAutos = 0;
        $perdidasMerma = 0;

        $valorPorFamilia = [];
        $categoriasMap = [];

        $rangos = [
            '0-30' => 0,
            '31-60' => 0,
            '61-90' => 0,
            '91-150' => 0,
            '150+' => 0
        ];

        $rangosOro = $rangos;
        $rangosVarios = $rangos;
        $rangosAutos = $rangos;

        $sucLabels = [];
        $sucValores = [];
        $sucAntiguedad = [];

        $topArticulos = [];

        foreach ($sucursalesSeleccionadas as $sucursal) {
            try {
                $dbName = 'sistema_prendario_' . $sucursal->id_valora_mas;
                $connectionName = 'inv_dynamic';

                $config = $baseConfig;
                $config['database'] = $dbName;
                Config::set("database.connections.$connectionName", $config);
                DB::purge($connectionName);

                // ================= INVENTARIO PISO DE VENTA (MovimientosIndicadorBC - Bazar / Histórico) =================
                $items = DB::connection($connectionName)->select("
                    SELECT 
                        'Oro' as tipo_cat,
                        COALESCE(pre.prenda, 'ALHAJA') as id,
                        CASE 
                            WHEN a.kilataje BETWEEN 8 AND 26 THEN 'ORO' 
                            WHEN a.kilataje BETWEEN 500 AND 999 THEN 'PLATA' 
                            ELSE COALESCE(NULLIF(TRIM(cat.categoria), ''), 'OTRAS ALHAJAS') 
                        END as cat_nombre,
                        h.prestamo,
                        COALESCE(a.p_venta, h.f_movimiento) as fecha,
                        CASE 
                            WHEN a.kilataje BETWEEN 8 AND 26 THEN 'Oro' 
                            WHEN a.kilataje BETWEEN 500 AND 999 THEN 'Plata' 
                            ELSE 'Varios' 
                        END as categoria,
                        a.cod_prenda
                    FROM (
                        SELECT h.cod_prenda, h.prestamo, h.cod_estatus_prenda, h.f_movimiento,
                               ROW_NUMBER() OVER (PARTITION BY h.cod_prenda ORDER BY h.f_movimiento DESC, h.id_historico DESC) AS rn
                        FROM historico_articulos h
                        WHERE h.cod_tipo_prenda = 1 AND h.f_movimiento <= :f1
                    ) h
                    INNER JOIN alhajas a ON a.cod_alhaja = h.cod_prenda
                    LEFT JOIN prendas pre ON pre.cod_prenda = a.cod_prenda AND pre.cod_tipo_prenda = 1
                    LEFT JOIN categorias cat ON cat.cod_categoria = pre.cod_categoria
                    WHERE h.rn = 1 AND h.cod_estatus_prenda IN (9)

                    UNION ALL

                    SELECT 
                        'Varios' as tipo_cat,
                        COALESCE(pre.prenda, 'VARIOS') as id,
                        COALESCE(NULLIF(TRIM(cat.categoria), ''), 'VARIOS') as cat_nombre,
                        h.prestamo,
                        COALESCE(v.p_venta, h.f_movimiento) as fecha,
                        'Varios' as categoria,
                        v.cod_prenda
                    FROM (
                        SELECT h.cod_prenda, h.prestamo, h.cod_estatus_prenda, h.f_movimiento,
                               ROW_NUMBER() OVER (PARTITION BY h.cod_prenda ORDER BY h.f_movimiento DESC, h.id_historico DESC) AS rn
                        FROM historico_articulos h
                        WHERE h.cod_tipo_prenda = 3 AND h.f_movimiento <= :f2
                    ) h
                    INNER JOIN varios v ON v.cod_varios = h.cod_prenda
                    LEFT JOIN prendas pre ON pre.cod_prenda = v.cod_prenda AND pre.cod_tipo_prenda = 3
                    LEFT JOIN categorias cat ON cat.cod_categoria = pre.cod_categoria
                    WHERE h.rn = 1 AND h.cod_estatus_prenda IN (9)

                    UNION ALL

                    SELECT 
                        'Autos' as tipo_cat,
                        COALESCE(pre.prenda, 'AUTO') as id,
                        COALESCE(NULLIF(TRIM(cat.categoria), ''), 'AUTOS') as cat_nombre,
                        h.prestamo,
                        COALESCE(au.p_venta, h.f_movimiento) as fecha,
                        'Autos' as categoria,
                        au.cod_prenda
                    FROM (
                        SELECT h.cod_prenda, h.prestamo, h.cod_estatus_prenda, h.f_movimiento,
                               ROW_NUMBER() OVER (PARTITION BY h.cod_prenda ORDER BY h.f_movimiento DESC, h.id_historico DESC) AS rn
                        FROM historico_articulos h
                        WHERE h.cod_tipo_prenda = 2 AND h.f_movimiento <= :f3
                    ) h
                    INNER JOIN autos au ON au.cod_auto = h.cod_prenda
                    LEFT JOIN prendas pre ON pre.cod_prenda = au.cod_prenda AND pre.cod_tipo_prenda = 2
                    LEFT JOIN categorias cat ON cat.cod_categoria = pre.cod_categoria
                    WHERE h.rn = 1 AND h.cod_estatus_prenda IN (9)
                ", [
                    'f1' => $fechaFin,
                    'f2' => $fechaFin,
                    'f3' => $fechaFin
                ]);

                // Obtener ventas del periodo para la rotación (Costo o Venta)
                $ventasRes = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(dv.venta10), 0) as total_ventas
                    FROM detalle_venta dv
                    INNER JOIN ventas ve ON ve.cod_venta = dv.cod_venta
                    WHERE ve.f_cancela IS NULL AND ve.f_venta BETWEEN ? AND ?
                ", [$fechaInicio, $fechaFin]);

                $ventasAcumuladas += (float) $ventasRes->total_ventas;

                $sucValor = 0;
                $sucDias = 0;
                $sucCount = 0;

                $fechaCorteCarbon = \Carbon\Carbon::parse($fechaFin);

                foreach ($items as $item) {
                    $dias = 0;
                    if ($item->fecha) {
                        $itemFecha = \Carbon\Carbon::parse($item->fecha);
                        $dias = $itemFecha->lessThanOrEqualTo($fechaCorteCarbon) ? (int) $itemFecha->diffInDays($fechaCorteCarbon) : 0;
                    }
                    $valor = (float)$item->prestamo;

                    $valorTotalInventario += $valor;
                    $totalArticulosN++;
                    $totalDias += $dias;

                    $sucValor += $valor;
                    $sucDias += $dias;
                    $sucCount++;

                    // Categorías y Conteo
                    if ($item->categoria == 'Oro') {
                        $valorOro += $valor;
                        $countOro++;
                    } elseif ($item->categoria == 'Autos') {
                        $valorAutos += $valor;
                        $countAutos++;
                    } else {
                        $valorVarios += $valor;
                        $countVarios++;
                    }

                    // Familia (usamos el nombre de la prenda como familia referencial)
                    if (!isset($valorPorFamilia[$item->id])) {
                        $valorPorFamilia[$item->id] = 0;
                    }
                    $valorPorFamilia[$item->id] += $valor;

                    // Distribución por Categoría real (en Alhajas se determina por kilataje real para evitar cruces de catálogo)
                    $catNombreNorm = mb_strtoupper(trim((string) ($item->cat_nombre ?? 'SIN CATEGORÍA')), 'UTF-8');
                    if ($catNombreNorm === '') {
                        $catNombreNorm = 'SIN CATEGORÍA';
                    }
                    $macroFamilia = $item->tipo_cat === 'Oro'
                        ? 'Alhajas'
                        : ($item->tipo_cat === 'Autos' ? 'Autos' : 'Varios');
                    $catKey = $macroFamilia . '||' . $catNombreNorm;

                    if (!isset($categoriasMap[$catKey])) {
                        $categoriasMap[$catKey] = [
                            'categoria' => $catNombreNorm,
                            'familia' => $macroFamilia,
                            'piezas' => 0,
                            'valor' => 0.0,
                            'total_dias' => 0,
                            'mas_90' => 0,
                        ];
                    }
                    $categoriasMap[$catKey]['piezas']++;
                    $categoriasMap[$catKey]['valor'] += $valor;
                    $categoriasMap[$catKey]['total_dias'] += $dias;
                    if ($dias > 90) {
                        $categoriasMap[$catKey]['mas_90']++;
                    }

                    // Rangos
                    if ($dias <= 30) {
                        $rangos['0-30']++;
                        if ($item->categoria == 'Oro') $rangosOro['0-30']++;
                        elseif ($item->categoria == 'Autos') $rangosAutos['0-30']++;
                        else $rangosVarios['0-30']++;
                    } elseif ($dias <= 60) {
                        $rangos['31-60']++;
                        if ($item->categoria == 'Oro') $rangosOro['31-60']++;
                        elseif ($item->categoria == 'Autos') $rangosAutos['31-60']++;
                        else $rangosVarios['31-60']++;
                    } elseif ($dias <= 90) {
                        $rangos['61-90']++;
                        if ($item->categoria == 'Oro') $rangosOro['61-90']++;
                        elseif ($item->categoria == 'Autos') $rangosAutos['61-90']++;
                        else $rangosVarios['61-90']++;
                    } elseif ($dias <= 150) {
                        $rangos['91-150']++;
                        if ($item->categoria == 'Oro') $rangosOro['91-150']++;
                        elseif ($item->categoria == 'Autos') $rangosAutos['91-150']++;
                        else $rangosVarios['91-150']++;
                    } else {
                        $rangos['150+']++;
                        if ($item->categoria == 'Oro') $rangosOro['150+']++;
                        elseif ($item->categoria == 'Autos') $rangosAutos['150+']++;
                        else $rangosVarios['150+']++;
                    }

                    // Top artículos
                    $topArticulos[] = [
                        'articulo' => $item->id,
                        'cod_prenda' => $item->cod_prenda,
                        'sucursal' => $sucursal->nombre,
                        'familia' => $item->categoria,
                        'dias' => $dias,
                        'valor' => $valor
                    ];
                }

                $sucLabels[] = $sucursal->nombre;
                $sucValores[] = $sucValor;
                $sucAntiguedad[] = $sucCount > 0 ? $sucDias / $sucCount : 0;

                // ================= PÉRDIDAS Y MERMA =================
                // Estatus comúnmente usados para bajas, siniestros o robos (ej. 11, 12, 15)
                $perdidasQuery = DB::connection($connectionName)->selectOne("
                    SELECT 
                        (SELECT COALESCE(SUM(prestamo), 0) FROM alhajas WHERE cod_estatus_prenda IN (11, 12, 15)) +
                        (SELECT COALESCE(SUM(prestamo), 0) FROM varios WHERE cod_estatus_prenda IN (11, 12, 15)) +
                        (SELECT COALESCE(SUM(prestamo), 0) FROM autos WHERE cod_estatus_prenda IN (11, 12, 15)) as total_perdidas
                ");
                $perdidasMerma += (float) $perdidasQuery->total_perdidas;

                // ================= NUEVOS CÁLCULOS DE FLUJO (PISO DE VENTA) =================
                
                // 1. Inventario Inicial: Items que estaban en Piso de Venta (status 9) al inicio de la fecha seleccionada (usando histórico)
                $invInicialQ = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(h.prestamo), 0) AS total
                    FROM (
                        SELECT h.prestamo, h.cod_estatus_prenda,
                               ROW_NUMBER() OVER (PARTITION BY h.cod_prenda, h.cod_tipo_prenda ORDER BY h.f_movimiento DESC, h.id_historico DESC) AS rn
                        FROM historico_articulos h
                        WHERE h.f_movimiento < :fIni
                    ) h
                    WHERE h.rn = 1 AND h.cod_estatus_prenda = 9
                ", [':fIni' => $fechaInicio]);
                $globalInventarioInicial += (float)($invInicialQ->total ?? 0);

                // 2. Dotaciones (Transferencias/Sourcing y Compras Directas): Items que entraron a Piso de Venta sin contrato (cod_contrato IS NULL)
                $dotacionesQ = DB::connection($connectionName)->selectOne("
                    SELECT 
                        COALESCE(SUM(CASE WHEN tipo_dotacion = 0 OR tipo_dotacion IS NULL THEN prestamo ELSE 0 END), 0) AS sourcing,
                        COALESCE(SUM(CASE WHEN tipo_dotacion = 1 THEN prestamo ELSE 0 END), 0) AS compra_directa
                    FROM (
                        SELECT tipo_dotacion, prestamo 
                        FROM alhajas 
                        WHERE cod_estatus_prenda = 9 AND cod_contrato IS NULL AND p_venta BETWEEN :fIni1 AND :fFin1
                        
                        UNION ALL
                        
                        SELECT tipo_dotacion, prestamo 
                        FROM varios 
                        WHERE cod_estatus_prenda = 9 AND cod_contrato IS NULL AND p_venta BETWEEN :fIni2 AND :fFin2
                        
                        UNION ALL
                        
                        SELECT NULL AS tipo_dotacion, prestamo 
                        FROM autos 
                        WHERE cod_estatus_prenda = 9 AND cod_contrato IS NULL AND p_venta BETWEEN :fIni3 AND :fFin3
                    ) as t
                ", [
                    ':fIni1' => $fechaInicio, ':fFin1' => $fechaFin,
                    ':fIni2' => $fechaInicio, ':fFin2' => $fechaFin,
                    ':fIni3' => $fechaInicio, ':fFin3' => $fechaFin
                ]);

                $sourcingVal = (float)($dotacionesQ->sourcing ?? 0);
                $compraDirectaVal = (float)($dotacionesQ->compra_directa ?? 0);

                $globalDotacionesSourcing += $sourcingVal;
                $globalDotacionesCompraDirecta += $compraDirectaVal;
                $globalDotaciones += ($sourcingVal + $compraDirectaVal);

                // 3. Depositaria (entradas por vencimiento/adjudicación a status 9): normal pawn items adjudicated (cod_contrato IS NOT NULL)
                $depositariaQ = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(prestamo), 0) AS total
                    FROM (
                        SELECT prestamo FROM alhajas WHERE cod_estatus_prenda = 9 AND cod_contrato IS NOT NULL AND p_venta BETWEEN :fIni1 AND :fFin1
                        UNION ALL
                        SELECT prestamo FROM varios WHERE cod_estatus_prenda = 9 AND cod_contrato IS NOT NULL AND p_venta BETWEEN :fIni2 AND :fFin2
                        UNION ALL
                        SELECT prestamo FROM autos WHERE cod_estatus_prenda = 9 AND cod_contrato IS NOT NULL AND p_venta BETWEEN :fIni3 AND :fFin3
                    ) as t
                ", [
                    ':fIni1' => $fechaInicio, ':fFin1' => $fechaFin,
                    ':fIni2' => $fechaInicio, ':fFin2' => $fechaFin,
                    ':fIni3' => $fechaInicio, ':fFin3' => $fechaFin
                ]);
                $globalDepositaria += (float)($depositariaQ->total ?? 0);

                // 4. Devolución de Crédito: Movimientos de tipo 23
                $devolucionQ = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(mo.monto10), 0) AS total
                    FROM movimientos mo
                    WHERE mo.cod_tipo_movimiento = 23 AND mo.f_cancela IS NULL AND mo.f_alta BETWEEN :fIni AND :fFin
                ", [':fIni' => $fechaInicio, ':fFin' => $fechaFin]);
                $globalDevolucion += (float)($devolucionQ->total ?? 0);

                // 5. Remate de Apartados Vencidos (estimado en 0 por defecto)
                $globalRemate += 0;

                // 6. Ventas (salida de piso): Ya obtenido en $ventasRes->total_ventas
                $globalVentas += (float)$ventasRes->total_ventas;

                // 7. Apartados (items que pasaron de piso a apartado status 4):
                $apartadosQ = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(prestamo), 0) AS total
                    FROM (
                        SELECT a.prestamo FROM alhajas a
                        INNER JOIN detalle_apartado da ON da.cod_prenda = a.cod_alhaja
                        INNER JOIN apartados ap ON ap.cod_apartado = da.cod_apartado
                        WHERE ap.f_apartado BETWEEN :fIni1 AND :fFin1
                        
                        UNION ALL
                        
                        SELECT v.prestamo FROM varios v
                        INNER JOIN detalle_apartado da ON da.cod_prenda = v.cod_varios
                        INNER JOIN apartados ap ON ap.cod_apartado = da.cod_apartado
                        WHERE ap.f_apartado BETWEEN :fIni2 AND :fFin2
                        
                        UNION ALL
                        
                        SELECT au.prestamo FROM autos au
                        INNER JOIN detalle_apartado da ON da.cod_prenda = au.cod_auto
                        INNER JOIN apartados ap ON ap.cod_apartado = da.cod_apartado
                        WHERE ap.f_apartado BETWEEN :fIni3 AND :fFin3
                    ) as t
                ", [
                    ':fIni1' => $fechaInicio, ':fFin1' => $fechaFin,
                    ':fIni2' => $fechaInicio, ':fFin2' => $fechaFin,
                    ':fIni3' => $fechaInicio, ':fFin3' => $fechaFin
                ]);
                $globalApartado += (float)($apartadosQ->total ?? 0);

                // 8. Salidas (Mermas, Bajas, Siniestros, Robos):
                $salidasQ = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(ar.prestamo), 0) AS total
                    FROM salidas_inventario sal
                    INNER JOIN detalle_salida_inventario det ON sal.cod_salida = det.cod_salida
                    INNER JOIN motivo_salida ms ON sal.cod_motivo = ms.cod_motivo
                    INNER JOIN alhajas ar ON det.cod_prenda = ar.cod_alhaja
                    WHERE ms.motivo IN ('FUNDICION', 'MERMA', 'SINIESTRO', 'ROBO', 'BAJA') AND sal.f_salida BETWEEN :fIni AND :fFin
                ", [':fIni' => $fechaInicio, ':fFin' => $fechaFin]);
                $globalSalidas += (float)($salidasQ->total ?? 0);

                // 9. Traspasos:
                $traspasosQ = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(ar.prestamo), 0) AS total
                    FROM salidas_inventario sal
                    INNER JOIN detalle_salida_inventario det ON sal.cod_salida = det.cod_salida
                    INNER JOIN motivo_salida ms ON sal.cod_motivo = ms.cod_motivo
                    INNER JOIN alhajas ar ON det.cod_prenda = ar.cod_alhaja
                    WHERE ms.motivo = 'TRASPASO' AND sal.f_salida BETWEEN :fIni AND :fFin
                ", [':fIni' => $fechaInicio, ':fFin' => $fechaFin]);
                $globalTraspaso += (float)($traspasosQ->total ?? 0);

                // 10. Refrendos Extemporáneos (renovaciones de artículos que ya estaban en piso de venta):
                $refExtQ = DB::connection($connectionName)->selectOne("
                    SELECT COALESCE(SUM(total), 0) AS total
                    FROM (
                        SELECT 
                            (mo.monto10 / 
                                (SELECT IF(COUNT(*)=0,1,COUNT(*)) FROM alhajas WHERE cod_contrato = con.cod_seguimiento)
                            ) AS total
                        FROM movimientos mo 
                        INNER JOIN contratos con ON con.cod_contrato = mo.cod_contrato
                        INNER JOIN alhajas al ON al.cod_contrato = con.cod_seguimiento
                        WHERE con.f_cancelacion IS NULL 
                          AND con.cod_tipo_prenda = 1 
                          AND mo.cod_tipo_movimiento = 2
                          AND mo.f_alta BETWEEN :fIni1 AND :fFin1
                          AND al.p_venta IS NOT NULL
                          AND al.p_venta <= mo.f_alta

                        UNION ALL

                        SELECT 
                            (mo.monto10 / 
                                (SELECT IF(COUNT(*)=0,1,COUNT(*)) FROM autos WHERE cod_contrato = con.cod_seguimiento)
                            ) AS total
                        FROM movimientos mo 
                        INNER JOIN contratos con ON con.cod_contrato = mo.cod_contrato
                        INNER JOIN autos au ON au.cod_contrato = con.cod_seguimiento
                        WHERE con.f_cancelacion IS NULL 
                          AND con.cod_tipo_prenda = 2 
                          AND mo.cod_tipo_movimiento = 2
                          AND mo.f_alta BETWEEN :fIni2 AND :fFin2
                          AND au.p_venta IS NOT NULL
                          AND au.p_venta <= mo.f_alta

                        UNION ALL

                        SELECT 
                            (mo.monto10 / 
                                (SELECT IF(COUNT(*)=0,1,COUNT(*)) FROM varios WHERE cod_contrato = con.cod_seguimiento)
                            ) AS total
                        FROM movimientos mo 
                        INNER JOIN contratos con ON con.cod_contrato = mo.cod_contrato
                        INNER JOIN varios va ON va.cod_contrato = con.cod_seguimiento
                        WHERE con.f_cancelacion IS NULL 
                          AND con.cod_tipo_prenda = 3 
                          AND mo.cod_tipo_movimiento = 2
                          AND mo.f_alta BETWEEN :fIni3 AND :fFin3
                          AND va.p_venta IS NOT NULL
                          AND va.p_venta <= mo.f_alta
                    ) AS t
                ", [
                    ':fIni1' => $fechaInicio, ':fFin1' => $fechaFin,
                    ':fIni2' => $fechaInicio, ':fFin2' => $fechaFin,
                    ':fIni3' => $fechaInicio, ':fFin3' => $fechaFin
                ]);
                $globalRefExt += (float)($refExtQ->total ?? 0);

            } catch (\Exception $e) {
                Log::error("Error inventario {$sucursal->nombre}: " . $e->getMessage());
            }
        }

        // ================= KPIs =================
        $antiguedadPromedio = $totalArticulosN > 0 ? $totalDias / $totalArticulosN : 0;

        $porcentajeMas30 = $totalArticulosN > 0 ? (($rangos['31-60'] + $rangos['61-90'] + $rangos['91-150'] + $rangos['150+']) / $totalArticulosN) * 100 : 0;
        $porcentajeMas60 = $totalArticulosN > 0 ? (($rangos['61-90'] + $rangos['91-150'] + $rangos['150+']) / $totalArticulosN) * 100 : 0;
        $porcentajeMas90 = $totalArticulosN > 0 ? (($rangos['91-150'] + $rangos['150+']) / $totalArticulosN) * 100 : 0;
        $porcentajeMas150 = $totalArticulosN > 0 ? ($rangos['150+'] / $totalArticulosN) * 100 : 0;

        // Ordenar top
        usort($topArticulos, fn($a, $b) => $b['dias'] <=> $a['dias']);
        $topArticulos = array_slice($topArticulos, 0, 10);

        // Construir Distribución por Categoría en Piso de Venta
        $distribucionCategorias = [];
        foreach ($categoriasMap as $catData) {
            $piezas = (int) $catData['piezas'];
            $val = round((float) $catData['valor'], 2);
            $distribucionCategorias[] = [
                'categoria' => $catData['categoria'],
                'familia' => $catData['familia'],
                'piezas' => $piezas,
                'valor' => $val,
                'porcentaje_valor' => $valorTotalInventario > 0 ? round(($val / $valorTotalInventario) * 100, 1) : 0.0,
                'porcentaje_piezas' => $totalArticulosN > 0 ? round(($piezas / $totalArticulosN) * 100, 1) : 0.0,
                'ticket_promedio' => $piezas > 0 ? round($val / $piezas, 2) : 0.0,
                'antiguedad_promedio' => $piezas > 0 ? round($catData['total_dias'] / $piezas, 1) : 0.0,
                'mas_90' => (int) $catData['mas_90'],
                'porcentaje_mas_90' => $piezas > 0 ? round(($catData['mas_90'] / $piezas) * 100, 1) : 0.0,
            ];
        }
        usort($distribucionCategorias, fn($a, $b) => $b['valor'] <=> $a['valor']);

        // Top 10 categorías + bloque "Otras categorías" para gráfica
        $topCatsChart = array_slice($distribucionCategorias, 0, 10);
        $otrasCats = array_slice($distribucionCategorias, 10);
        $chartCatLabels = array_map(fn($c) => $c['categoria'], $topCatsChart);
        $chartCatValores = array_map(fn($c) => $c['valor'], $topCatsChart);
        $chartCatPiezas = array_map(fn($c) => $c['piezas'], $topCatsChart);
        $chartCatFamilias = array_map(fn($c) => $c['familia'], $topCatsChart);

        if (!empty($otrasCats)) {
            $chartCatLabels[] = 'OTRAS (' . count($otrasCats) . ')';
            $chartCatValores[] = round(array_sum(array_column($otrasCats, 'valor')), 2);
            $chartCatPiezas[] = (int) array_sum(array_column($otrasCats, 'piezas'));
            $chartCatFamilias[] = 'Otras';
        }

        // Rotación de Inventario (Ventas periodo / Valor Inventario actual como proxy del promedio)
        $rotacionInventario = $valorTotalInventario > 0 ? ($ventasAcumuladas / $valorTotalInventario) : 0;

        $totalIngresos = $globalInventarioInicial + $globalDotaciones + $globalDepositaria + $globalDevolucion + $globalRemate;
        $totalEgresos = $globalVentas + $globalApartado + $globalSalidas + $globalTraspaso + $globalRefExt;
        $inventarioPisoNeto = $valorTotalInventario;

        return response()->json([
            'valorTotalInventario' => $valorTotalInventario,
            'totalArticulosN' => $totalArticulosN,
            'antiguedadPromedioDias' => round($antiguedadPromedio, 1),
            'rotacionInventario' => round($rotacionInventario, 2),
            
            // Nuevas métricas de flujo del Piso de Venta
            'inventarioInicial' => $globalInventarioInicial,
            'dotaciones' => $globalDotaciones,
            'dotacionesSourcing' => $globalDotacionesSourcing,
            'dotacionesCompraDirecta' => $globalDotacionesCompraDirecta,
            'depositaria' => $globalDepositaria,
            'devolucion' => $globalDevolucion,
            'remate' => $globalRemate,
            'ventas' => $globalVentas,
            'apartado' => $globalApartado,
            'salidas' => $globalSalidas,
            'traspaso' => $globalTraspaso,
            'refrendoExtemporaneo' => $globalRefExt,
            'ingresosTotales' => $totalIngresos,
            'egresosTotales' => $totalEgresos,
            'inventarioPisoNeto' => $inventarioPisoNeto,

            'valorOro' => $valorOro,
            'valorVarios' => $valorVarios,
            'valorAutos' => $valorAutos,
            'countOro' => $countOro,
            'countVarios' => $countVarios,
            'countAutos' => $countAutos,
            'valorPorFamilia' => $valorPorFamilia,

            'porcentajeMas30' => round($porcentajeMas30, 1),
            'porcentajeMas60' => round($porcentajeMas60, 1),
            'porcentajeMas90' => round($porcentajeMas90, 1),
            'porcentajeMas150' => round($porcentajeMas150, 1),

            'perdidasMerma' => $perdidasMerma,

            'chartValorAntiguedadSucursal' => [
                'labels' => $sucLabels,
                'valores' => $sucValores,
                'antiguedad' => $sucAntiguedad
            ],

            'chartDistribucionAntiguedad' => [
                'labels' => ['0-30', '31-60', '61-90', '91-150', '150+'],
                'data_oro' => array_values($rangosOro),
                'data_varios' => array_values($rangosVarios),
                'data_autos' => array_values($rangosAutos),
            ],

            'distribucionCategorias' => $distribucionCategorias,
            'chartDistribucionCategoria' => [
                'labels' => $chartCatLabels,
                'valores' => $chartCatValores,
                'piezas' => $chartCatPiezas,
                'familias' => $chartCatFamilias,
            ],

            'topArticulosAnejos' => $topArticulos
        ]);
    }

    public function topMarcas(Request $request)
    {
        $codPrenda = $request->input('cod_prenda');
        $sucursalId = $request->input('sucursal_id');

        $sucursales = Sucursal::whereNotNull('id_valora_mas')->get();
        if ($sucursalId) {
            $sucursalesSeleccionadas = $sucursales->filter(fn($s) => (string)$s->id_valora_mas === (string)$sucursalId);
        } else {
            $sucursalesSeleccionadas = $sucursales;
        }

        $baseConfig = Config::get('database.connections.mysql');
        $rankingsMarcas = [];

        foreach ($sucursalesSeleccionadas as $sucursal) {
            $dbName = 'sistema_prendario_' . $sucursal->id_valora_mas;
            $connectionName = 'dynamic_kpi_marcas_piso_' . $sucursal->id_valora_mas;

            try {
                if ($baseConfig) {
                    $config = $baseConfig;
                    $config['database'] = $dbName;
                    Config::set("database.connections.{$connectionName}", $config);
                    DB::purge($connectionName);
                } else {
                    throw new \Exception("Base MySQL configuration not found.");
                }

                // Query for varios and autos in status 9 (Piso de Venta)
                $topMarcasQ = DB::connection($connectionName)->select("
                    SELECT mar.marca, SUM(t.total_movs) as total_movs, SUM(t.monto) as monto
                    FROM (
                        SELECT va.cod_marca, COUNT(va.cod_varios) as total_movs, SUM(va.prestamo) as monto
                        FROM varios va
                        WHERE va.cod_estatus_prenda = 9
                          AND va.cod_prenda = :codPrenda1
                        GROUP BY va.cod_marca
                        
                        UNION ALL
                        
                        SELECT au.cod_marca, COUNT(au.cod_auto) as total_movs, SUM(au.prestamo) as monto
                        FROM autos au
                        WHERE au.cod_estatus_prenda = 9
                          AND au.cod_prenda = :codPrenda2
                        GROUP BY au.cod_marca
                    ) as t
                    INNER JOIN marcas mar ON mar.cod_marca = t.cod_marca
                    GROUP BY mar.marca
                    ORDER BY total_movs DESC
                ", [
                    ':codPrenda1' => $codPrenda,
                    ':codPrenda2' => $codPrenda
                ]);

                foreach ($topMarcasQ as $row) {
                    $key = $row->marca;
                    if (!isset($rankingsMarcas[$key])) {
                        $rankingsMarcas[$key] = ['marca' => $key, 'total' => 0, 'monto' => 0];
                    }
                    $rankingsMarcas[$key]['total'] += (int)$row->total_movs;
                    $rankingsMarcas[$key]['monto'] += (float)$row->monto;
                }

            } catch (\Exception $e) {
                Log::error("Error top marcas piso sucursal {$sucursal->nombre}: " . $e->getMessage());
                continue;
            }
        }

        // Ordenar y limitar al top 10
        usort($rankingsMarcas, function($a, $b) { return $b['total'] <=> $a['total']; });
        $rankingsMarcas = array_slice($rankingsMarcas, 0, 10);

        return response()->json($rankingsMarcas);
    }
}