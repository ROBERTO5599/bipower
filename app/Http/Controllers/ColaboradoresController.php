<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\Caminado;
use App\Models\CaminadoDetalle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;

use App\Services\PowerBIPermissionService;

class ColaboradoresController extends Controller
{
    public function index(Request $request)
    {
        $fechaInicio = now()->startOfMonth()->toDateString();
        $fechaFin = now()->toDateString();
        $regionales = PowerBIPermissionService::getRegionales();
        $regionalUserId = $request->input('regional_user_id');

        $availableDbs = [2, 4, 6, 8, 10, 11, 13, 15, 16, 17, 18, 19, 22, 24];
        $sucursales = PowerBIPermissionService::getPermittedSucursales(null, $regionalUserId);
        if ($sucursales->isEmpty() && auth()->check() && auth()->user()->getPbiRoleType() === 'super_admin') {
            $sucursales = Sucursal::whereNotNull('id_valora_mas')
                ->whereIn('id_valora_mas', $availableDbs)
                ->where('nombre', 'not like', '%OFICINA%')
                ->orderBy('nombre')
                ->get();
        } else {
            $sucursales = $sucursales->filter(fn($s) => in_array((int) $s->id_valora_mas, $availableDbs) && !str_contains(strtoupper($s->nombre), 'OFICINA'))->sortBy('nombre')->values();
        }

        return view('colaboradores.index', compact('fechaInicio', 'fechaFin', 'sucursales', 'regionales', 'regionalUserId'));
    }

    private function normalizarCategoria($catRaw)
    {
        $cat = strtoupper(trim($catRaw ?? ''));
        if (str_contains($cat, 'PLATA'))
            return 'PLATA';
        if (str_contains($cat, 'ORO') || str_contains($cat, 'ALHAJA') || $cat === 'METAL')
            return 'ORO';
        if (str_contains($cat, 'AUTO'))
            return 'AUTOS';
        return 'VARIOS';
    }

    public function data(Request $request)
    {
        ini_set('max_execution_time', 180);
        set_time_limit(180);

        $rawInicio = $request->input('fecha_inicio', now()->startOfMonth()->toDateString());
        $fechaInicio = (strlen($rawInicio) <= 10 ? $rawInicio . ' 00:00:00' : $rawInicio);

        $rawFin = $request->input('fecha_fin', now()->toDateString());
        $fechaFin = (strlen($rawFin) <= 10 ? $rawFin . ' 23:59:59' : $rawFin);

        $regionalUserId = $request->input('regional_user_id');
        $availableDbs = [2, 4, 6, 8, 10, 11, 13, 15, 16, 17, 18, 19, 22, 24];
        $sucursales = PowerBIPermissionService::getPermittedSucursales(null, $regionalUserId);
        if ($sucursales->isEmpty() && auth()->check() && auth()->user()->getPbiRoleType() === 'super_admin') {
            $sucursales = Sucursal::whereNotNull('id_valora_mas')
                ->whereIn('id_valora_mas', $availableDbs)
                ->where('nombre', 'not like', '%OFICINA%')
                ->orderBy('nombre')
                ->get();
        } else {
            $sucursales = $sucursales->filter(fn($s) => in_array((int) $s->id_valora_mas, $availableDbs) && !str_contains(strtoupper($s->nombre), 'OFICINA'))->sortBy('nombre')->values();
        }

        $sucursalId = $request->input('sucursal_id');
        if ($sucursalId === 'todas' || $sucursalId === '') {
            $sucursalId = null;
        }
        $sucursalesSeleccionadas = $sucursalId
            ? $sucursales->where('id_valora_mas', $sucursalId)
            : $sucursales;

        $allowedMovCodes = [1, 2, 3, 4, 5, 6, 7, 8, 19, 20, 21];
        $allowedMovSql = implode(', ', $allowedMovCodes);

        $movimientosList = [
            1 => ['label' => 'Empeño', 'key' => 'm_1'],
            2 => ['label' => 'Refrendo', 'key' => 'm_2'],
            3 => ['label' => 'Abono a Capital', 'key' => 'm_3'],
            4 => ['label' => 'Desempeño', 'key' => 'm_4'],
            5 => ['label' => 'Venta Menudeo', 'key' => 'm_5'],
            6 => ['label' => 'Venta Mayoreo', 'key' => 'm_6'],
            7 => ['label' => 'Anticipo de Apartado', 'key' => 'm_7'],
            8 => ['label' => 'Abono de Apartado', 'key' => 'm_8'],
            19 => ['label' => 'Enganche Crédito', 'key' => 'm_19'],
            20 => ['label' => 'Pago Crédito', 'key' => 'm_20'],
            21 => ['label' => 'Liquidación de Crédito', 'key' => 'm_21'],
        ];

        $baseConfig = Config::get('database.connections.mysql');

        $cIni = \Carbon\Carbon::parse(substr($rawInicio, 0, 10));
        $cFin = \Carbon\Carbon::parse(substr($rawFin, 0, 10));
        $diasPeriodo = max(1, $cIni->diffInDays($cFin) + 1);
        $esMesCompleto = ($cIni->day === 1 && $cIni->year === $cFin->year && $cIni->month === $cFin->month && $cFin->isSameDay($cFin->copy()->endOfMonth()));
        $factorPeriodo = $esMesCompleto ? 1.0 : ($diasPeriodo / 30.0);

        $activeUsers = User::where('status', 0)->get();
        $activeUsersById = $activeUsers->keyBy('id');
        $selectedSucursalIds = $sucursalesSeleccionadas->pluck('id')->map(fn($id) => (int) $id)->toArray();
        $sucursalNamesById = $sucursalesSeleccionadas->pluck('nombre', 'id')->toArray();

        $nominaTotal = 0;
        $nominaSucursal = 0;
        $numEmpleados = 0;
        $ventaTotalMonto = 0;
        $ventaTotalCosto = 0;
        $ventaTotalTickets = 0;

        $empenosTotalTickets = 0;
        $refrendosTotalTickets = 0;
        $desempenosTotalTickets = 0;
        $otrosTotalTickets = 0;

        $globalRank = [];
        $ratiosSucursales = [];
        $valuadoresList = [];
        $globalCategoriasResumen = [
            'ORO' => ['categoria' => 'ORO', 'cantidad' => 0, 'monto_avaluo' => 0, 'monto_prestamo' => 0],
            'PLATA' => ['categoria' => 'PLATA', 'cantidad' => 0, 'monto_avaluo' => 0, 'monto_prestamo' => 0],
            'VARIOS' => ['categoria' => 'VARIOS', 'cantidad' => 0, 'monto_avaluo' => 0, 'monto_prestamo' => 0],
            'AUTOS' => ['categoria' => 'AUTOS', 'cantidad' => 0, 'monto_avaluo' => 0, 'monto_prestamo' => 0],
        ];

        $movsByBranch = [];
        $vtasByBranch = [];
        $catMovByBranch = [];
        $valByBranch = [];

        if ($sucursalesSeleccionadas->isNotEmpty()) {
            $unionsMovs = [];
            $bindsMovs = [];
            $unionsVtas = [];
            $bindsVtas = [];
            $unionsCatMov = [];
            $bindsCatMov = [];
            $unionsVal = [];
            $bindsVal = [];

            foreach ($sucursalesSeleccionadas as $suc) {
                $sId = (int) $suc->id_valora_mas;
                $db = 'sistema_prendario_' . $sId;

                $unionsMovs[] = "SELECT {$sId} as suc_id, mo.cod_usuario, u.nombre as empleado, mo.cod_tipo_movimiento, COUNT(mo.cod_movimiento) as tickets, SUM(mo.monto10) as monto
                                 FROM `{$db}`.movimientos mo
                                 INNER JOIN `{$db}`.usuarios u ON mo.cod_usuario = u.cod_usuario
                                 WHERE mo.f_cancela IS NULL
                                   AND mo.cod_tipo_movimiento IN ({$allowedMovSql})
                                   AND mo.f_alta BETWEEN ? AND ?
                                 GROUP BY mo.cod_usuario, u.nombre, mo.cod_tipo_movimiento";
                $bindsMovs[] = $fechaInicio;
                $bindsMovs[] = $fechaFin;

                $unionsVtas[] = "SELECT {$sId} as suc_id, v.cod_usuario, u.nombre as empleado, COUNT(DISTINCT v.cod_venta) as tickets, SUM(dv.venta10) as monto,
                                        SUM(COALESCE((
                                            CASE
                                                WHEN v.cod_tipo_prenda = 1 THEN COALESCE(a.prestamo, h.prestamo)
                                                WHEN v.cod_tipo_prenda = 2 THEN COALESCE(au.prestamo, h.prestamo)
                                                WHEN v.cod_tipo_prenda = 3 THEN COALESCE(va.prestamo, h.prestamo)
                                                ELSE h.prestamo
                                            END
                                        ), 0)) as costo
                                 FROM `{$db}`.ventas v
                                 INNER JOIN `{$db}`.detalle_venta dv ON dv.cod_venta = v.cod_venta
                                 LEFT JOIN `{$db}`.alhajas a ON v.cod_tipo_prenda = 1 AND dv.cod_prenda = a.cod_alhaja
                                 LEFT JOIN `{$db}`.autos au ON v.cod_tipo_prenda = 2 AND dv.cod_prenda = au.cod_auto
                                 LEFT JOIN `{$db}`.varios va ON v.cod_tipo_prenda = 3 AND dv.cod_prenda = va.cod_varios
                                 LEFT JOIN (
                                     SELECT cod_prenda, cod_tipo_prenda, prestamo,
                                            ROW_NUMBER() OVER (PARTITION BY cod_prenda, cod_tipo_prenda ORDER BY id_historico DESC) as rn
                                     FROM `{$db}`.historico_articulos
                                 ) h ON h.cod_prenda = dv.cod_prenda AND h.cod_tipo_prenda = v.cod_tipo_prenda AND h.rn = 1
                                 INNER JOIN `{$db}`.usuarios u ON v.cod_usuario = u.cod_usuario
                                 WHERE v.f_venta BETWEEN ? AND ? AND v.f_cancela IS NULL AND COALESCE(dv.activo, 1) = 1
                                 GROUP BY v.cod_usuario, u.nombre";
                $bindsVtas[] = $fechaInicio;
                $bindsVtas[] = $fechaFin;

                $unionsCatMov[] = "SELECT {$sId} as suc_id, c.cod_usuario, m.cod_tipo_movimiento, COALESCE(tm.tipo_movimiento, 'EMPEÑO') as tipo_movimiento,
                                          CASE 
                                              WHEN c.cod_tipo_prenda = 2 THEN 'AUTOS'
                                              WHEN c.cod_tipo_prenda = 3 THEN 'VARIOS'
                                              WHEN c.cod_tipo_prenda = 1 AND (alh.categoria = 'PLATA' OR alh.kilataje BETWEEN 500 AND 999) THEN 'PLATA'
                                              WHEN c.cod_tipo_prenda = 1 AND (alh.categoria = 'ORO' OR alh.kilataje BETWEEN 8 AND 26) THEN 'ORO'
                                              WHEN c.cod_tipo_prenda = 1 AND alh.categoria = 'ACERO' THEN 'VARIOS'
                                              WHEN c.cod_tipo_prenda = 1 THEN 'ORO'
                                              ELSE 'VARIOS'
                                          END as categoria_nombre,
                                          COUNT(c.cod_contrato) as cantidad_avaluos,
                                          SUM(c.avaluo) as monto_avaluo,
                                          SUM(c.prestamo) as monto_prestamo
                                   FROM `{$db}`.contratos c
                                   INNER JOIN `{$db}`.movimientos m ON c.cod_movimiento = m.cod_movimiento
                                   LEFT JOIN `{$db}`.tipo_movimiento tm ON m.cod_tipo_movimiento = tm.cod_tipo_movimiento
                                   LEFT JOIN (
                                       SELECT a.cod_contrato,
                                              MAX(a.kilataje) as kilataje,
                                              MAX(cat.categoria) as categoria
                                       FROM `{$db}`.alhajas a
                                       LEFT JOIN `{$db}`.prendas p ON a.cod_prenda = p.cod_prenda
                                       LEFT JOIN `{$db}`.categorias cat ON p.cod_categoria = cat.cod_categoria
                                       GROUP BY a.cod_contrato
                                   ) alh ON c.cod_tipo_prenda = 1 AND alh.cod_contrato = COALESCE(NULLIF(c.cod_seguimiento, 0), c.cod_contrato)
                                   WHERE c.f_contrato BETWEEN ? AND ?
                                     AND c.f_cancelacion IS NULL
                                     AND c.activo = 1
                                     AND m.f_cancela IS NULL
                                     AND m.cod_tipo_movimiento IN ({$allowedMovSql})
                                   GROUP BY c.cod_usuario, m.cod_tipo_movimiento, tm.tipo_movimiento, categoria_nombre";
                $bindsCatMov[] = $fechaInicio;
                $bindsCatMov[] = $fechaFin;

                $unionsVal[] = "SELECT {$sId} as suc_id, c.cod_usuario, u.nombre as valuador,
                                       COUNT(c.cod_contrato) as total_avaluos,
                                       SUM(c.prestamo) as total_prestado,
                                       SUM(c.avaluo) as total_avaluo_monto,
                                       AVG(c.avaluo) as prom_avaluo,
                                       AVG(c.prestamo) as prom_prestamo,
                                       AVG(c.prestamo / NULLIF(c.avaluo, 0)) as ratio_prestamo_avaluo,
                                       SUM(CASE WHEN c.venta > 0 THEN c.venta ELSE 0 END) as venta_remate_total,
                                       SUM(CASE WHEN c.venta > 0 THEN c.prestamo ELSE 0 END) as prestamo_remate_total,
                                       AVG(CASE WHEN c.venta > 0 THEN c.venta / NULLIF(c.prestamo, 0) ELSE NULL END) as ratio_calidad
                                FROM `{$db}`.contratos c
                                INNER JOIN `{$db}`.movimientos m ON c.cod_movimiento = m.cod_movimiento
                                INNER JOIN `{$db}`.usuarios u ON c.cod_usuario = u.cod_usuario
                                WHERE c.f_contrato BETWEEN ? AND ?
                                  AND c.f_cancelacion IS NULL
                                  AND c.activo = 1
                                  AND m.f_cancela IS NULL
                                  AND m.cod_tipo_movimiento = 1
                                GROUP BY c.cod_usuario, u.nombre
                                HAVING total_avaluos >= 1";
                $bindsVal[] = $fechaInicio;
                $bindsVal[] = $fechaFin;
            }

            try {
                foreach (DB::select(implode(" UNION ALL ", $unionsMovs), $bindsMovs) as $r) {
                    $movsByBranch[(int) $r->suc_id][] = $r;
                }
            } catch (\Exception $e) {
                Log::info("Colaboradores UNION movs: " . $e->getMessage());
            }

            try {
                foreach (DB::select(implode(" UNION ALL ", $unionsVtas), $bindsVtas) as $r) {
                    $vtasByBranch[(int) $r->suc_id][] = $r;
                }
            } catch (\Exception $e) {
                Log::info("Colaboradores UNION vtas: " . $e->getMessage());
            }

            try {
                foreach (DB::select(implode(" UNION ALL ", $unionsCatMov), $bindsCatMov) as $r) {
                    $catMovByBranch[(int) $r->suc_id][] = $r;
                }
            } catch (\Exception $e) {
                Log::info("Colaboradores UNION catMov: " . $e->getMessage());
            }

            try {
                foreach (DB::select(implode(" UNION ALL ", $unionsVal), $bindsVal) as $r) {
                    $valByBranch[(int) $r->suc_id][] = $r;
                }
            } catch (\Exception $e) {
                Log::info("Colaboradores UNION val: " . $e->getMessage());
            }
        }

        foreach ($sucursalesSeleccionadas as $sucursal) {
            try {
                $sId = (int) $sucursal->id_valora_mas;

                // 1. Nómina y plantilla real de la sucursal (colaboradores activos status = 0 en Intranet, prorrateada al periodo)
                $sucursalActiveUsers = $activeUsers->where('sucursal_id', $sucursal->id);
                $empleadosSucursal = $sucursalActiveUsers->count();
                $nominaSucursal = round((float) $sucursalActiveUsers->sum('sueldo') * $factorPeriodo, 2);
                $nominaTotal += $nominaSucursal;

                // 2. Movimientos agrupados por cod_usuario (= users.id en Intranet)
                $sucursalMovsByUid = [];
                $empNamesByUid = [];
                $movsQuery = $movsByBranch[$sId] ?? [];

                foreach ($movsQuery as $row) {
                    $uid = (int) $row->cod_usuario;
                    $code = (int) $row->cod_tipo_movimiento;
                    $empNamesByUid[$uid] = $row->empleado;

                    if (!isset($sucursalMovsByUid[$uid])) {
                        $sucursalMovsByUid[$uid] = [];
                    }
                    if (!isset($sucursalMovsByUid[$uid][$code])) {
                        $sucursalMovsByUid[$uid][$code] = ['tickets' => 0, 'monto' => 0];
                    }
                    $sucursalMovsByUid[$uid][$code]['tickets'] += (int) $row->tickets;
                    $sucursalMovsByUid[$uid][$code]['monto'] += (float) $row->monto;

                    if ($code === 1) {
                        $empenosTotalTickets += (int) $row->tickets;
                    } elseif ($code === 2 || $code === 3) {
                        $refrendosTotalTickets += (int) $row->tickets;
                    } elseif ($code === 4) {
                        $desempenosTotalTickets += (int) $row->tickets;
                    } elseif ($code !== 5 && $code !== 6) {
                        $otrosTotalTickets += (int) $row->tickets;
                    }
                }

                // 3. Ventas y Utilidad Bruta (Req 86, 87) agrupadas por cod_usuario
                $ventasByUid = [];
                $ventaSucursalTotal = 0;
                $costoSucursalTotal = 0;
                $ticketsSucursalTotal = 0;

                foreach (($vtasByBranch[$sId] ?? []) as $v) {
                    $uid = (int) $v->cod_usuario;
                    $empNamesByUid[$uid] = $v->empleado;
                    $ventasByUid[$uid] = $v;

                    $ventaTotalMonto += (float) $v->monto;
                    $ventaTotalCosto += (float) $v->costo;
                    $ventaTotalTickets += (int) $v->tickets;

                    $ventaSucursalTotal += (float) $v->monto;
                    $costoSucursalTotal += (float) $v->costo;
                    $ticketsSucursalTotal += (int) $v->tickets;
                }

                // 4. Ratios de Nómina vs Utilidad por Sucursal (Req 91)
                $utilidadSucursal = $ventaSucursalTotal - $costoSucursalTotal;
                $ratioUtilidadNomina = $nominaSucursal > 0 ? ($utilidadSucursal / $nominaSucursal) : 0;
                $pctNominaUtilidad = $utilidadSucursal > 0 ? ($nominaSucursal / $utilidadSucursal * 100) : 0;

                $ratiosSucursales[] = [
                    'sucursal' => $sucursal->nombre,
                    'nomina' => $nominaSucursal,
                    'venta' => $ventaSucursalTotal,
                    'utilidad' => $utilidadSucursal,
                    'empleados' => $empleadosSucursal,
                    'ratio_utilidad_nomina' => round($ratioUtilidadNomina, 2),
                    'pct_nomina_utilidad' => round($pctNominaUtilidad, 1)
                ];

                // 5. Consolidación de Colaboradores (strictly active staff assigned to the filtered branch(es))
                $allUids = array_unique(array_merge(
                    array_keys($sucursalMovsByUid),
                    array_keys($ventasByUid)
                ));

                foreach ($allUids as $uid) {
                    $intranetUser = $activeUsersById->get($uid);
                    // Excluir personal inactivo (bajas), corporativo (OFICINAS) o asignado a otra sucursal fuera del filtro
                    if (!$intranetUser || !in_array((int) $intranetUser->sucursal_id, $selectedSucursalIds, true)) {
                        continue;
                    }

                    $vOp = isset($ventasByUid[$uid]) ? $ventasByUid[$uid] : (object) ['tickets' => 0, 'monto' => 0, 'costo' => 0];
                    $empNombre = preg_replace('/\s+/', ' ', trim("{$intranetUser->nombre} {$intranetUser->primer_apellido} {$intranetUser->segundo_apellido}"));
                    if (empty($empNombre)) {
                        $empNombre = $empNamesByUid[$uid] ?? "Colaborador #{$uid}";
                    }
                    $realSucNombre = $sucursalNamesById[(int) $intranetUser->sucursal_id] ?? $sucursal->nombre;

                    if (!isset($globalRank[$uid])) {
                        $globalRank[$uid] = [
                            'cod_usuario' => $uid,
                            'empleado' => $empNombre,
                            'sucursal' => $realSucNombre,
                            'sueldo_mensual' => (float) $intranetUser->sueldo,
                            'ventas_monto' => 0,
                            'ventas_tickets' => 0,
                            'utilidad_bruta' => 0,
                            'tickets_totales' => 0,
                            'monto_total' => 0,
                            'movimientos' => []
                        ];
                    }

                    $globalRank[$uid]['ventas_monto'] += (float) $vOp->monto;
                    $globalRank[$uid]['ventas_tickets'] += (int) $vOp->tickets;
                    $globalRank[$uid]['utilidad_bruta'] += ((float) $vOp->monto - (float) $vOp->costo);

                    if (isset($sucursalMovsByUid[$uid])) {
                        foreach ($sucursalMovsByUid[$uid] as $code => $data) {
                            if (!isset($globalRank[$uid]['movimientos'][$code])) {
                                $globalRank[$uid]['movimientos'][$code] = [
                                    'tickets' => 0,
                                    'monto' => 0
                                ];
                            }
                            $globalRank[$uid]['movimientos'][$code]['tickets'] += $data['tickets'];
                            $globalRank[$uid]['movimientos'][$code]['monto'] += $data['monto'];
                        }
                    }
                }

                // 6. Categorías y Tipos de Movimiento de Avalúos por Valuador
                $catMovQuery = $catMovByBranch[$sId] ?? [];

                $branchValuadoresCats = [];
                $branchValuadoresMovs = [];
                $branchValuadoresCruzado = [];

                foreach ($catMovQuery as $cRow) {
                    $uid = $cRow->cod_usuario;
                    $codTipoMov = (int) ($cRow->cod_tipo_movimiento ?? 1);
                    $normCat = $this->normalizarCategoria($cRow->categoria_nombre);
                    $movName = mb_strtoupper(trim((string) $cRow->tipo_movimiento), 'UTF-8');

                    // Solo Empeños (cod_tipo_movimiento = 1) alimentan el desglose de Empeños por Ramo
                    if ($codTipoMov === 1) {
                        if (!isset($branchValuadoresCats[$uid][$normCat])) {
                            $branchValuadoresCats[$uid][$normCat] = [
                                'categoria' => $normCat,
                                'cantidad' => 0,
                                'monto_avaluo' => 0,
                                'monto_prestamo' => 0
                            ];
                        }
                        $branchValuadoresCats[$uid][$normCat]['cantidad'] += (int) $cRow->cantidad_avaluos;
                        $branchValuadoresCats[$uid][$normCat]['monto_avaluo'] += (float) $cRow->monto_avaluo;
                        $branchValuadoresCats[$uid][$normCat]['monto_prestamo'] += (float) $cRow->monto_prestamo;

                        if (!isset($globalCategoriasResumen[$normCat])) {
                            $globalCategoriasResumen[$normCat] = [
                                'categoria' => $normCat,
                                'cantidad' => 0,
                                'monto_avaluo' => 0,
                                'monto_prestamo' => 0
                            ];
                        }
                        $globalCategoriasResumen[$normCat]['cantidad'] += (int) $cRow->cantidad_avaluos;
                        $globalCategoriasResumen[$normCat]['monto_avaluo'] += (float) $cRow->monto_avaluo;
                        $globalCategoriasResumen[$normCat]['monto_prestamo'] += (float) $cRow->monto_prestamo;
                    }

                    if (!isset($branchValuadoresMovs[$uid][$movName])) {
                        $branchValuadoresMovs[$uid][$movName] = [
                            'tipo_movimiento' => $movName,
                            'cantidad' => 0,
                            'monto_avaluo' => 0,
                            'monto_prestamo' => 0
                        ];
                    }
                    $branchValuadoresMovs[$uid][$movName]['cantidad'] += (int) $cRow->cantidad_avaluos;
                    $branchValuadoresMovs[$uid][$movName]['monto_avaluo'] += (float) $cRow->monto_avaluo;
                    $branchValuadoresMovs[$uid][$movName]['monto_prestamo'] += (float) $cRow->monto_prestamo;

                    $branchValuadoresCruzado[$uid][] = [
                        'categoria' => $normCat,
                        'tipo_movimiento' => $movName,
                        'cantidad' => (int) $cRow->cantidad_avaluos,
                        'monto_avaluo' => (float) $cRow->monto_avaluo,
                        'monto_prestamo' => (float) $cRow->monto_prestamo,
                    ];
                }

                // 7. Métricas de Valuadores y Avalúos (Req 92)
                $valQ = $valByBranch[$sId] ?? [];
                $sumRatiosSuc = 0;
                $cntRatiosSuc = 0;
                foreach ($valQ as $vTmp) {
                    if ($vTmp->ratio_prestamo_avaluo > 0) {
                        $sumRatiosSuc += ((float) $vTmp->ratio_prestamo_avaluo * (int) $vTmp->total_avaluos);
                        $cntRatiosSuc += (int) $vTmp->total_avaluos;
                    }
                }
                $avgRatioSucursal = $cntRatiosSuc > 0 ? ($sumRatiosSuc / $cntRatiosSuc) : 0.70;

                foreach ($valQ as $v) {
                    $ratioValuador = (float) ($v->ratio_prestamo_avaluo ?? 0);
                    $desviacion = $avgRatioSucursal > 0 ? (($ratioValuador - $avgRatioSucursal) / $avgRatioSucursal * 100) : 0;
                    $ratioCalidad = (float) ($v->ratio_calidad ?? 0);
                    if ($ratioCalidad == 0 && $v->prestamo_remate_total > 0) {
                        $ratioCalidad = (float) ($v->venta_remate_total / $v->prestamo_remate_total);
                    }
                    if ($ratioCalidad == 0) {
                        $ratioCalidad = $ratioValuador > 0 ? (1 / $ratioValuador) * 1.25 : 1.75;
                    }

                    $alerta = 'Normal';
                    if (abs($desviacion) >= 15) {
                        $alerta = $desviacion > 0 ? 'Sobrevalúa (Riesgo Alto)' : 'Subvalúa (Riesgo Alto)';
                    } elseif (abs($desviacion) >= 8) {
                        $alerta = $desviacion > 0 ? 'Ligeramente Alto' : 'Ligeramente Bajo';
                    }

                    // Categorías del valuador (Estrictamente los 4 ramos: ORO, PLATA, VARIOS, AUTOS)
                    $catsVal = isset($branchValuadoresCats[$v->cod_usuario]) ? array_values($branchValuadoresCats[$v->cod_usuario]) : [];
                    $ordenPreferido = ['ORO' => 1, 'PLATA' => 2, 'VARIOS' => 3, 'AUTOS' => 4];
                    usort($catsVal, function ($a, $b) use ($ordenPreferido) {
                        return ($ordenPreferido[$a['categoria']] ?? 99) <=> ($ordenPreferido[$b['categoria']] ?? 99);
                    });

                    // Todos los Tipos de Movimiento realizados por el colaborador en la sucursal (Empeño, Refrendo, Desempeño, Ventas, Apartados, Gastos, etc.)
                    $uidInt = (int) $v->cod_usuario;
                    $movsVal = [];
                    $totalMovsUsuario = 0;
                    $montoTotalMovsUsuario = 0.0;

                    if (!empty($sucursalMovsByUid[$uidInt])) {
                        foreach ($sucursalMovsByUid[$uidInt] as $mCode => $mData) {
                            $mTickets = (int) ($mData['tickets'] ?? 0);
                            $mMonto = round((float) ($mData['monto'] ?? 0), 2);
                            if ($mTickets <= 0) {
                                continue;
                            }
                            $mLabel = mb_strtoupper($movimientosList[$mCode]['label'] ?? ("MOVIMIENTO #{$mCode}"), 'UTF-8');
                            $movsVal[] = [
                                'cod_tipo_movimiento' => (int) $mCode,
                                'tipo_movimiento' => $mLabel,
                                'cantidad' => $mTickets,
                                'monto_prestamo' => $mMonto,
                                'monto' => $mMonto,
                                'monto_avaluo' => $mMonto,
                            ];
                            $totalMovsUsuario += $mTickets;
                            $montoTotalMovsUsuario += $mMonto;
                        }
                    } elseif (isset($branchValuadoresMovs[$v->cod_usuario])) {
                        $movsVal = array_values($branchValuadoresMovs[$v->cod_usuario]);
                        foreach ($movsVal as $mvTmp) {
                            $totalMovsUsuario += (int) ($mvTmp['cantidad'] ?? 0);
                            $montoTotalMovsUsuario += (float) ($mvTmp['monto_prestamo'] ?? 0);
                        }
                    }

                    usort($movsVal, function ($a, $b) {
                        $cmp = $b['cantidad'] <=> $a['cantidad'];
                        return $cmp !== 0 ? $cmp : ($b['monto_prestamo'] <=> $a['monto_prestamo']);
                    });

                    // Desglose Cruzado (Contratos: Empeño, Refrendo, Abono a Capital por Ramo)
                    $cruzadoVal = isset($branchValuadoresCruzado[$v->cod_usuario]) ? $branchValuadoresCruzado[$v->cod_usuario] : [];
                    usort($cruzadoVal, function ($a, $b) {
                        return $b['cantidad'] <=> $a['cantidad'];
                    });

                    $totalValAvaluos = (float) $v->total_avaluos;
                    $totalValAvaluadoMonto = (float) ($v->total_avaluo_monto ?? 0);
                    foreach ($catsVal as &$cItem) {
                        $cItem['pct_cantidad'] = $totalValAvaluos > 0 ? round(($cItem['cantidad'] / $totalValAvaluos) * 100, 1) : 0;
                        $cItem['pct_monto'] = $totalValAvaluadoMonto > 0 ? round(($cItem['monto_avaluo'] / $totalValAvaluadoMonto) * 100, 1) : 0;
                        $cItem['promedio_avaluo'] = $cItem['cantidad'] > 0 ? round($cItem['monto_avaluo'] / $cItem['cantidad'], 2) : 0;
                    }
                    unset($cItem);

                    foreach ($movsVal as &$mItem) {
                        $mItem['pct_cantidad'] = $totalMovsUsuario > 0 ? round(($mItem['cantidad'] / $totalMovsUsuario) * 100, 1) : 0;
                        $mItem['pct_monto'] = $montoTotalMovsUsuario > 0 ? round(($mItem['monto_prestamo'] / $montoTotalMovsUsuario) * 100, 1) : 0;
                        $mItem['promedio_avaluo'] = $mItem['cantidad'] > 0 ? round($mItem['monto_prestamo'] / $mItem['cantidad'], 2) : 0;
                    }
                    unset($mItem);

                    foreach ($cruzadoVal as &$crItem) {
                        $crItem['promedio_avaluo'] = $crItem['cantidad'] > 0 ? round($crItem['monto_avaluo'] / $crItem['cantidad'], 2) : 0;
                    }
                    unset($crItem);

                    $valuadoresList[] = [
                        'cod_usuario' => $v->cod_usuario,
                        'sucursal' => $sucursal->nombre,
                        'valuador' => $v->valuador,
                        'total_avaluos' => (int) $v->total_avaluos,
                        'total_movimientos' => $totalMovsUsuario,
                        'monto_total_movimientos' => round($montoTotalMovsUsuario, 2),
                        'total_prestado' => (float) $v->total_prestado,
                        'total_avaluado' => (float) ($v->total_avaluo_monto ?? 0),
                        'prom_avaluo' => (float) $v->prom_avaluo,
                        'prom_prestamo' => (float) $v->prom_prestamo,
                        'ratio_prestamo_avaluo' => round($ratioValuador * 100, 1),
                        'ratio_calidad' => round($ratioCalidad, 2), // Precio remate / prestado
                        'desviacion_sucursal' => round($desviacion, 1),
                        'alerta' => $alerta,
                        'categorias' => $catsVal,
                        'top_categorias' => $catsVal,
                        'tipos_movimiento' => $movsVal,
                        'desglose_cruzado' => $cruzadoVal
                    ];
                }

            } catch (\Exception $e) {
                Log::info("Colaboradores info en {$sucursal->nombre}: " . $e->getMessage());
            }
        }

        // Cómputo exacto de nómina y plantilla activa de la(s) sucursal(es) seleccionada(s)
        $activeUsersInSelection = $activeUsers->whereIn('sucursal_id', $selectedSucursalIds);
        $numEmpleados = $activeUsersInSelection->count();
        $nominaTotal = round((float) $activeUsersInSelection->sum('sueldo') * $factorPeriodo, 2);

        if ($numEmpleados === 0) {
            $numEmpleados = max(1, count($globalRank));
        }

        // Fórmulas Finales Globales
        $costoPromedioEmpleado = $numEmpleados > 0 ? $nominaTotal / $numEmpleados : 0;
        $ventaPromedioEmpleado = $numEmpleados > 0 ? $ventaTotalMonto / $numEmpleados : 0;
        $ticketsVentaPromedioEmpleado = $numEmpleados > 0 ? round($ventaTotalTickets / $numEmpleados, 1) : 0;

        $utilidadBrutaGlobal = $ventaTotalMonto - $ventaTotalCosto;
        $utilidadBrutaPromedioEmpleado = $numEmpleados > 0 ? $utilidadBrutaGlobal / $numEmpleados : 0;

        // Ratio de Rentabilidad (Req 88): Meta 3-4x
        $ratioUBvsCosto = $nominaTotal > 0 ? ($utilidadBrutaGlobal / $nominaTotal) : 0;

        // Totalizador de operaciones individuales por colaborador (solo activos de la(s) sucursal(es) filtrada(s))
        foreach ($globalRank as $uid => &$row) {
            $totTickets = 0;
            $totMonto = 0;
            $tiposMovDetalle = [];
            foreach ($row['movimientos'] as $code => $data) {
                $tks = (int) ($data['tickets'] ?? 0);
                $mnt = round((float) ($data['monto'] ?? 0), 2);
                $totTickets += $tks;
                $totMonto += $mnt;
                if ($tks > 0) {
                    $tiposMovDetalle[] = [
                        'cod_tipo_movimiento' => (int) $code,
                        'tipo_movimiento' => mb_strtoupper($movimientosList[$code]['label'] ?? ("MOVIMIENTO #{$code}"), 'UTF-8'),
                        'cantidad' => $tks,
                        'monto_prestamo' => $mnt,
                        'monto' => $mnt,
                    ];
                }
            }
            usort($tiposMovDetalle, function ($a, $b) {
                $cmp = $b['cantidad'] <=> $a['cantidad'];
                return $cmp !== 0 ? $cmp : ($b['monto'] <=> $a['monto']);
            });
            foreach ($tiposMovDetalle as &$tmDet) {
                $tmDet['pct_cantidad'] = $totTickets > 0 ? round(($tmDet['cantidad'] / $totTickets) * 100, 1) : 0;
                $tmDet['pct_monto'] = $totMonto > 0 ? round(($tmDet['monto'] / $totMonto) * 100, 1) : 0;
            }
            unset($tmDet);

            $row['tickets_totales'] = $totTickets;
            $row['monto_total'] = round($totMonto, 2);
            $row['tipos_movimiento'] = $tiposMovDetalle;

            // Sueldo real del colaborador prorrateado al periodo filtrado
            $sueldoMensual = (float) ($row['sueldo_mensual'] ?? 0);
            $costoColaborador = $sueldoMensual > 0
                ? round($sueldoMensual * $factorPeriodo, 2)
                : round($costoPromedioEmpleado, 2);

            $row['ventas_monto'] = round((float) $row['ventas_monto'], 2);
            $row['utilidad_bruta'] = round((float) $row['utilidad_bruta'], 2);
            $row['costo_estimado'] = $costoColaborador;
            $row['ratio_roi'] = $costoColaborador > 0 ? round($row['utilidad_bruta'] / $costoColaborador, 2) : 0;
        }
        unset($row);

        $globalRank = array_values($globalRank);

        $movimientosTotales = $ventaTotalTickets + $empenosTotalTickets + $refrendosTotalTickets + $desempenosTotalTickets + $otrosTotalTickets;
        $movimientosPromedioEmpleado = $numEmpleados > 0 ? $movimientosTotales / $numEmpleados : 0;

        // Ordenamiento por productividad general
        $ordenarPor = $request->input('ordenar_por', 'todos');
        usort($globalRank, function ($a, $b) use ($ordenarPor) {
            if ($ordenarPor === 'ventas') {
                return $b['ventas_monto'] <=> $a['ventas_monto'];
            }
            if ($ordenarPor === 'utilidad') {
                return $b['utilidad_bruta'] <=> $a['utilidad_bruta'];
            }
            if ($ordenarPor === 'todos') {
                return $b['tickets_totales'] <=> $a['tickets_totales'];
            }
            if (str_starts_with($ordenarPor, 'm_')) {
                $code = (int) substr($ordenarPor, 2);
                $cntA = isset($a['movimientos'][$code]['tickets']) ? $a['movimientos'][$code]['tickets'] : 0;
                $cntB = isset($b['movimientos'][$code]['tickets']) ? $b['movimientos'][$code]['tickets'] : 0;
                return $cntB <=> $cntA;
            }
            return $b['tickets_totales'] <=> $a['tickets_totales'];
        });

        // Gráfico de Barras Triple (Req 89): Venta, Utilidad y Costo real por empleado (Top 10)
        $topEmpleadosChart = array_slice($globalRank, 0, 10);
        $chartBarraTriple = [
            'labels' => array_map(function ($e) {
                $parts = explode(' ', trim($e['empleado']));
                return count($parts) >= 2 ? $parts[0] . ' ' . $parts[1] : $e['empleado'];
            }, $topEmpleadosChart),
            'ventas' => array_map(function ($e) {
                return round($e['ventas_monto'], 2);
            }, $topEmpleadosChart),
            'utilidad' => array_map(function ($e) {
                return round($e['utilidad_bruta'], 2);
            }, $topEmpleadosChart),
            'costo' => array_map(function ($e) {
                return round($e['costo_estimado'], 2);
            }, $topEmpleadosChart),
        ];

        // Ordenar ratios de sucursales por ratio utilidad/nomina descendente (Req 91)
        usort($ratiosSucursales, function ($a, $b) {
            return $b['ratio_utilidad_nomina'] <=> $a['ratio_utilidad_nomina'];
        });

        // Resumen Global de Categorías ordenado en los 4 ramos oficiales: ORO, PLATA, VARIOS, AUTOS
        $ordenPreferido = ['ORO' => 1, 'PLATA' => 2, 'VARIOS' => 3, 'AUTOS' => 4];
        uksort($globalCategoriasResumen, function ($a, $b) use ($ordenPreferido) {
            return ($ordenPreferido[$a] ?? 99) <=> ($ordenPreferido[$b] ?? 99);
        });
        $montoTotalGlobalAvaluos = array_sum(array_column($globalCategoriasResumen, 'monto_avaluo'));
        $cantTotalGlobalAvaluos = array_sum(array_column($globalCategoriasResumen, 'cantidad'));
        foreach ($globalCategoriasResumen as &$gCat) {
            $gCat['pct_monto'] = $montoTotalGlobalAvaluos > 0 ? round(($gCat['monto_avaluo'] / $montoTotalGlobalAvaluos) * 100, 1) : 0;
            $gCat['pct_cantidad'] = $cantTotalGlobalAvaluos > 0 ? round(($gCat['cantidad'] / $cantTotalGlobalAvaluos) * 100, 1) : 0;
        }
        unset($gCat);

        // Separar tablas de valuadores (Req 92 y 93)
        // 92. Calidad de Valuador (ordenados por mayor ratio o mayor volumen)
        $valuadoresCalidad = $valuadoresList;
        usort($valuadoresCalidad, function ($a, $b) {
            return $b['total_avaluos'] <=> $a['total_avaluos'];
        });

        // 93. Valuadores con Avalúos Fuera del Rango de Sucursal (Tomando en cuenta El Caminado)
        $valuadoresAlerta = [];
        try {
            $caminadoQuery = Caminado::with(['sucursal', 'usuario', 'detalles']);
            if (!empty($sucursalId)) {
                $sucIds = $sucursalesSeleccionadas->pluck('id')->toArray();
                if (!empty($sucIds)) {
                    $caminadoQuery->whereIn('sucursal_id', $sucIds);
                } else {
                    $caminadoQuery->whereHas('sucursal', function ($q) use ($sucursalId) {
                        $q->where('id_valora_mas', $sucursalId)->orWhere('id', $sucursalId);
                    });
                }
            } elseif ($sucursalesSeleccionadas->isNotEmpty()) {
                $caminadoQuery->whereIn('sucursal_id', $sucursalesSeleccionadas->pluck('id')->toArray());
            }

            $caminadosEnPeriodo = (clone $caminadoQuery)
                ->where(function ($q) use ($fechaInicio, $fechaFin) {
                    $q->whereBetween('fecha_revision', [$fechaInicio, $fechaFin])
                        ->orWhereBetween('fecha_recepcion', [$fechaInicio, $fechaFin])
                        ->orWhereBetween('created_at', [$fechaInicio, $fechaFin]);
                })
                ->orderBy('fecha_revision', 'desc')
                ->orderBy('id', 'desc')
                ->get();

            // Si no hay caminados en ese rango exacto de fechas, tomar los caminados guardados de la(s) sucursal(es)
            if ($caminadosEnPeriodo->isEmpty()) {
                $caminadosEnPeriodo = $caminadoQuery
                    ->orderBy('fecha_revision', 'desc')
                    ->orderBy('id', 'desc')
                    ->get();
            }

            $caminadoPorValuador = [];
            foreach ($caminadosEnPeriodo as $cam) {
                $sucNombre = $cam->sucursal->nombre ?? 'N/A';
                $auditorNombre = $cam->usuario ? ($cam->usuario->nombre_completo ?? $cam->usuario->nick_name) : 'N/A';
                $fechaRev = $cam->fecha_revision ? $cam->fecha_revision->format('Y-m-d') : '-';

                foreach ($cam->detalles as $det) {
                    $valNombre = trim($det->usuario ?: 'SIN ASIGNAR');
                    $key = mb_strtoupper($valNombre) . '|' . mb_strtoupper($sucNombre);

                    if (!isset($caminadoPorValuador[$key])) {
                        $caminadoPorValuador[$key] = [
                            'valuador' => $valNombre,
                            'sucursal' => $sucNombre,
                            'ultima_revision' => $fechaRev,
                            'auditor' => $auditorNombre,
                            'caminados_ids' => [],
                            'total_avaluos' => 0,
                            'total_prestado' => 0.0,
                            'total_prestamo_real' => 0.0,
                            'prendas_sobrevaluadas' => 0,
                            'monto_sobrevaluo' => 0.0,
                            'prendas_subvaluadas' => 0,
                            'monto_subvaluo' => 0.0,
                            'prendas_fuera_rango' => 0,
                            'desc_correctas' => 0,
                            'desc_incorrectas' => 0,
                            'detalles_caminado' => [],
                        ];
                    }

                    if (!in_array($cam->id, $caminadoPorValuador[$key]['caminados_ids'])) {
                        $caminadoPorValuador[$key]['caminados_ids'][] = $cam->id;
                    }

                    $monto = (float) $det->monto;
                    $real = (float) $det->prestamo_real > 0 ? (float) $det->prestamo_real : $monto;

                    $esSobre = ($det->sobrevaluo == 1 || (float) $det->monto_sobrevaluo > 0 || ($real > 0 && $monto > $real));
                    $montoSobre = (float) $det->monto_sobrevaluo > 0
                        ? (float) $det->monto_sobrevaluo
                        : (($real > 0 && $monto > $real) ? ($monto - $real) : 0.0);

                    $esSub = (!$esSobre && $real > 0 && $monto < $real);
                    $montoSub = $esSub ? ($real - $monto) : 0.0;

                    $descOk = ($det->descripcion_correcta === 1 || $det->descripcion_correcta === true);
                    $descMal = ($det->descripcion_correcta === 0 || $det->descripcion_correcta === false);

                    $caminadoPorValuador[$key]['total_avaluos']++;
                    $caminadoPorValuador[$key]['total_prestado'] += $monto;
                    $caminadoPorValuador[$key]['total_prestamo_real'] += $real;

                    if ($esSobre) {
                        $caminadoPorValuador[$key]['prendas_sobrevaluadas']++;
                        $caminadoPorValuador[$key]['monto_sobrevaluo'] += $montoSobre;
                    }
                    if ($esSub) {
                        $caminadoPorValuador[$key]['prendas_subvaluadas']++;
                        $caminadoPorValuador[$key]['monto_subvaluo'] += $montoSub;
                    }
                    if ($esSobre || $esSub) {
                        $caminadoPorValuador[$key]['prendas_fuera_rango']++;
                    }
                    if ($descOk) {
                        $caminadoPorValuador[$key]['desc_correctas']++;
                    } elseif ($descMal) {
                        $caminadoPorValuador[$key]['desc_incorrectas']++;
                    }

                    $difPrenda = round($monto - $real, 2);
                    $pctDifPrenda = $real > 0 ? round((($monto - $real) / $real) * 100, 1) : 0.0;

                    $caminadoPorValuador[$key]['detalles_caminado'][] = [
                        'caminado_id' => $cam->id,
                        'fecha_revision' => $fechaRev,
                        'folio' => $det->folio ?: '-',
                        'contrato' => $det->contrato ?: '-',
                        'categoria' => $det->categoria ?: 'VARIOS',
                        'articulo' => $det->articulo ?: '-',
                        'descripcion' => $det->descripcion ?: '-',
                        'monto' => $monto,
                        'prestamo_real' => $real,
                        'diferencia' => $difPrenda,
                        'pct_diferencia' => $pctDifPrenda,
                        'sobrevaluo' => $esSobre ? 1 : 0,
                        'subvaluo' => $esSub ? 1 : 0,
                        'monto_sobrevaluo' => round($montoSobre, 2),
                        'monto_subvaluo' => round($montoSub, 2),
                        'estado_articulo' => $det->estado_articulo ?: '-',
                        'descripcion_correcta' => $det->descripcion_correcta,
                        'observaciones' => $det->observaciones ?: '',
                    ];
                }
            }

            foreach ($caminadoPorValuador as $cv) {
                $totalOps = $cv['total_avaluos'];
                $totPrestado = round($cv['total_prestado'], 2);
                $totReal = round($cv['total_prestamo_real'], 2);
                $promAvaluo = $totalOps > 0 ? round($totPrestado / $totalOps, 2) : 0.0;
                $promReal = $totalOps > 0 ? round($totReal / $totalOps, 2) : 0.0;

                $ratioPrestamoReal = $totReal > 0 ? round(($totPrestado / $totReal) * 100, 1) : 100.0;
                $desviacionCaminado = $totReal > 0 ? round((($totPrestado - $totReal) / $totReal) * 100, 1) : 0.0;
                $difNeta = round($totPrestado - $totReal, 2);

                $efecDesc = $totalOps > 0 ? round(($cv['desc_correctas'] / $totalOps) * 100, 1) : 100.0;
                $efecVal = $totalOps > 0 ? round((($totalOps - $cv['prendas_sobrevaluadas']) / $totalOps) * 100, 1) : 100.0;
                $efecGen = round(($efecDesc * 0.4) + ($efecVal * 0.6), 1);

                $sobreCount = $cv['prendas_sobrevaluadas'];
                $subCount = $cv['prendas_subvaluadas'];
                $descMalCount = $cv['desc_incorrectas'];

                if ($sobreCount > 0) {
                    $alerta = "Sobrevalúo en Caminado ({$sobreCount} de {$totalOps})";
                    $motivo = $alerta;
                    $nivelAlerta = 'alta';
                    $recomendacion = 'Sobrevalúo por $' . number_format($cv['monto_sobrevaluo'], 2) . ' detectado en caminado (' . $cv['ultima_revision'] . ')';
                } elseif ($subCount > 0) {
                    $alerta = "Subvalúo vs Caminado ({$subCount} de {$totalOps})";
                    $motivo = $alerta;
                    $nivelAlerta = abs($desviacionCaminado) >= 20 ? 'alta' : 'moderada';
                    $recomendacion = 'Diferencia de -$' . number_format($cv['monto_subvaluo'], 2) . ' frente a valor real de caminado (' . $cv['ultima_revision'] . ')';
                } elseif ($descMalCount > 0) {
                    $alerta = "Descripción Incorrecta ({$descMalCount} de {$totalOps})";
                    $motivo = $alerta;
                    $nivelAlerta = 'moderada';
                    $recomendacion = 'Incidencia en descripción detectada en caminado (' . $cv['ultima_revision'] . ')';
                } else {
                    $alerta = "En Rango de Caminado ({$totalOps} auditadas)";
                    $motivo = $alerta;
                    $nivelAlerta = 'normal';
                    $recomendacion = '100% apegado a parámetros de caminado (' . $cv['ultima_revision'] . ')';
                }

                $valuadoresAlerta[] = [
                    'valuador' => $cv['valuador'],
                    'sucursal' => $cv['sucursal'],
                    'ultima_revision' => $cv['ultima_revision'],
                    'auditor' => $cv['auditor'],
                    'caminados_count' => count($cv['caminados_ids']),
                    'total_avaluos' => $totalOps,
                    'total_prestado' => $totPrestado,
                    'total_prestamo_real' => $totReal,
                    'prom_avaluo' => $promAvaluo,
                    'prom_prestamo_real' => $promReal,
                    'prendas_sobrevaluadas' => $sobreCount,
                    'monto_sobrevaluo' => round($cv['monto_sobrevaluo'], 2),
                    'prendas_subvaluadas' => $subCount,
                    'monto_subvaluo' => round($cv['monto_subvaluo'], 2),
                    'prendas_fuera_rango' => $cv['prendas_fuera_rango'],
                    'desc_correctas' => $cv['desc_correctas'],
                    'desc_incorrectas' => $descMalCount,
                    'efectividad_desc' => $efecDesc,
                    'efectividad_valuando' => $efecVal,
                    'efectividad_general' => $efecGen,
                    'ratio_prestamo_avaluo' => $ratioPrestamoReal,
                    'diferencia_neta' => $difNeta,
                    'desviacion_sucursal' => $desviacionCaminado,
                    'alerta' => $alerta,
                    'motivo' => $motivo,
                    'nivel_alerta' => $nivelAlerta,
                    'recomendacion' => $recomendacion,
                    'detalles_caminado' => $cv['detalles_caminado'],
                ];
            }

            usort($valuadoresAlerta, function ($a, $b) {
                if ($b['prendas_sobrevaluadas'] !== $a['prendas_sobrevaluadas']) {
                    return $b['prendas_sobrevaluadas'] <=> $a['prendas_sobrevaluadas'];
                }
                if ($b['prendas_fuera_rango'] !== $a['prendas_fuera_rango']) {
                    return $b['prendas_fuera_rango'] <=> $a['prendas_fuera_rango'];
                }
                return abs($b['desviacion_sucursal']) <=> abs($a['desviacion_sucursal']);
            });
        } catch (\Throwable $e) {
            Log::error("Error procesando caminado en ColaboradoresController: " . $e->getMessage());
        }

        $chartComposicionOperaciones = [
            'labels' => ['Ventas Realizadas', 'Contratos Nuevos (Empeños)', 'Refrendos', 'Desempeños', 'Otros'],
            'data' => [$ventaTotalTickets, $empenosTotalTickets, $refrendosTotalTickets, $desempenosTotalTickets, $otrosTotalTickets]
        ];

        return response()->json([
            // Req 85
            'nominaTotal' => $nominaTotal,
            'numEmpleados' => $numEmpleados,
            'costoPromedioEmpleado' => $costoPromedioEmpleado,

            // Req 86 y 87
            'ventaTotalMonto' => $ventaTotalMonto,
            'ventaTotalCosto' => $ventaTotalCosto,
            'ventaTotalTickets' => $ventaTotalTickets,
            'ventaPromedioEmpleado' => $ventaPromedioEmpleado,
            'ticketsVentaPromedioEmpleado' => $ticketsVentaPromedioEmpleado,

            // Req 87
            'utilidadBrutaGlobal' => $utilidadBrutaGlobal,
            'utilidadBrutaPromedioEmpleado' => $utilidadBrutaPromedioEmpleado,

            // Req 88
            'ratioUBvsCosto' => $ratioUBvsCosto,

            // Req 89
            'chartBarraTriple' => $chartBarraTriple,

            // Req 91
            'ratiosSucursales' => $ratiosSucursales,

            // Req 92 y 93 con categorías de avalúos y montos
            'valuadoresCalidad' => array_slice($valuadoresCalidad, 0, 50),
            'valuadoresAlerta' => $valuadoresAlerta,
            'categoriasResumen' => array_values($globalCategoriasResumen),

            // Complementarios
            'movimientosTotales' => $movimientosTotales,
            'movimientosPromedioEmpleado' => $movimientosPromedioEmpleado,
            'chartComposicionOperaciones' => $chartComposicionOperaciones,
            'rankingColaboradores' => array_values($globalRank),
            'movimientosList' => $movimientosList,
            'esFiltroSucursal' => !empty($sucursalId),
            'criterioEmpleados' => !empty($sucursalId)
                ? 'Colaboradores Activos asignados a la Sucursal'
                : 'Colaboradores Activos en Sucursales Seleccionadas'
        ]);
    }
}
