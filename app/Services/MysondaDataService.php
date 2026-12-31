<?php

namespace App\Services;

use App\Models\Sucursal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MysondaDataService
{
    /**
     * Genera el Resumen de Operaciones + Cartera + Inventario + Detalle completo
     * de todos los movimientos para una o varias sucursales MYSONDA.
     */
    public function getOperacionesReport(Collection $sucursales, string $fechaInicioDate, string $fechaFinDate): array
    {
        $dtStart = $fechaInicioDate . ' 00:00:00';
        $dtEnd = $fechaFinDate . ' 23:59:59';

        $resumen = $this->emptyResumen();
        $porSucursal = [];
        $errores = [];

        $detalles = [
            'unificado' => [],
            'empenos' => [],
            'refrendos' => [],
            'desempenos' => [],
            'ventas' => [],
            'apartados_liquidados' => [],
            'abonos' => [],
            'otros' => [],
            'auxiliar' => [],
        ];

        $baseConfig = Config::get('database.connections.mysql');

        foreach ($sucursales as $sucursal) {
            $idValora = (int) $sucursal->id_valora_mas;
            $dbName = 'sistema_prendario_' . $idValora;
            $connName = 'mysonda_dynamic_' . $idValora;

            try {
                $cfg = $baseConfig;
                $cfg['database'] = $dbName;
                Config::set("database.connections.{$connName}", $cfg);
                DB::purge($connName);

                $conn = DB::connection($connName);
                $branchData = $this->queryBranch($conn, $sucursal, $fechaInicioDate, $fechaFinDate, $dtStart, $dtEnd);

                $this->accumulateResumen($resumen, $branchData['resumen']);
                $porSucursal[] = [
                    'id_valora_mas' => $idValora,
                    'db_name' => $dbName,
                    'nombre' => trim((string) $sucursal->nombre),
                    'resumen' => $branchData['resumen'],
                ];

                foreach ($detalles as $key => $_) {
                    if (!empty($branchData['detalles'][$key])) {
                        array_push($detalles[$key], ...$branchData['detalles'][$key]);
                    }
                }
            } catch (\Throwable $e) {
                Log::error("Error consultando MySonda {$dbName}: " . $e->getMessage());
                $errores[] = [
                    'sucursal' => trim((string) $sucursal->nombre),
                    'db' => $dbName,
                    'error' => $e->getMessage(),
                ];
            } finally {
                DB::disconnect($connName);
            }
        }

        // Orden cronológico descendente en todos los detalles
        foreach ($detalles as $key => $rows) {
            usort($rows, fn($a, $b) => strcmp((string) ($b['fecha'] ?? ''), (string) ($a['fecha'] ?? '')));
            $detalles[$key] = $rows;
        }

        $this->roundResumen($resumen);

        return [
            'rango' => [
                'fecha_inicio' => $fechaInicioDate,
                'fecha_fin' => $fechaFinDate,
            ],
            'resumen' => $resumen,
            'por_sucursal' => $porSucursal,
            'detalles' => $detalles,
            'errores' => $errores,
        ];
    }

    /**
     * Genera el Reporte de Depositaría (todas las prendas activas en empeño:
     * detallesempeno + detallesempenoautos donde Cancelado=0, Pagado=0, Almoneda=0, Destino=0).
     */
    public function getDepositariaReport(Collection $sucursales): array
    {
        $items = [];
        $porSucursal = [];
        $errores = [];
        $baseConfig = Config::get('database.connections.mysql');
        $hoy = now()->toDateString();

        foreach ($sucursales as $sucursal) {
            $idValora = (int) $sucursal->id_valora_mas;
            $sucNombre = trim((string) $sucursal->nombre);
            $dbName = 'sistema_prendario_' . $idValora;
            $connName = 'mysonda_dep_' . $idValora;

            try {
                $cfg = $baseConfig;
                $cfg['database'] = $dbName;
                Config::set("database.connections.{$connName}", $cfg);
                DB::purge($connName);

                $conn = DB::connection($connName);

                // 1. Prendas regulares (Oro, Plata, Varios)
                $regularRows = $conn->select("
                    SELECT
                        e.ID AS IDEmpeno,
                        e.NumContrato,
                        e.Folio,
                        DATE_FORMAT(e.Fecha, '%Y-%m-%d') AS Fecha,
                        DATE_FORMAT(e.Vencimiento, '%Y-%m-%d') AS Vencimiento,
                        e.TipoTasa,
                        e.Serie AS EmpSerie,
                        e.Ubicacion AS EmpUbicacion,
                        TRIM(CONCAT(COALESCE(c.Nombre, ''), ' ', COALESCE(c.Apellido, ''))) AS Cliente,
                        de.ID AS IDDetalle,
                        de.Codigo,
                        COALESCE(de.Cantidad, 1) AS Cantidad,
                        COALESCE(de.Articulo, '') AS Articulo,
                        COALESCE(de.Estado, '') AS Hechura,
                        COALESCE(de.Marca, '') AS Marca,
                        COALESCE(de.Modelo, '') AS Modelo,
                        COALESCE(de.Serie, '') AS NoSerie,
                        COALESCE(de.Tamano, '') AS Tamano,
                        COALESCE(de.Color, '') AS Color,
                        COALESCE(de.Observaciones, '') AS Observaciones,
                        COALESCE(de.Peso, 0) AS PesoTotal,
                        COALESCE(de.PesoPiedras, 0) AS PesoPiedras,
                        COALESCE(de.Kilates, 0) AS KilatesId,
                        TRIM(COALESCE(k.Descripcion, '')) AS KilatesDesc,
                        COALESCE(de.Prestamo, 0) AS Prestamo,
                        COALESCE(de.Avaluo, 0) AS Avaluo,
                        COALESCE(de.Ubicacion, '') AS DetUbicacion,
                        COALESCE(t.Descripcion, '') AS TipoNombre
                    FROM empeno e
                    INNER JOIN detallesempeno de ON de.IDEmpeno = e.ID
                    LEFT JOIN clientes c ON c.ID = e.IDCliente
                    LEFT JOIN kilatajes k ON k.Clave = de.Kilates
                    LEFT JOIN tipo t ON t.ID = de.Tipo
                    WHERE e.Cancelado = 0
                      AND e.Pagado = 0
                      AND e.Almoneda = 0
                      AND e.Destino = 0
                    ORDER BY e.NumContrato ASC, de.ID ASC
                ");

                // 2. Autos en depositaría (detallesempenoautos)
                $autoRows = $conn->select("
                    SELECT
                        e.ID AS IDEmpeno,
                        e.NumContrato,
                        e.Folio,
                        DATE_FORMAT(e.Fecha, '%Y-%m-%d') AS Fecha,
                        DATE_FORMAT(e.Vencimiento, '%Y-%m-%d') AS Vencimiento,
                        e.TipoTasa,
                        e.Serie AS EmpSerie,
                        e.Ubicacion AS EmpUbicacion,
                        e.Prestamo AS EmpPrestamo,
                        e.Avaluo AS EmpAvaluo,
                        TRIM(CONCAT(COALESCE(c.Nombre, ''), ' ', COALESCE(c.Apellido, ''))) AS Cliente,
                        da.ID AS IDDetalle,
                        COALESCE(da.Codigo, '') AS Codigo,
                        COALESCE(da.MarcayModelo, '') AS MarcayModelo,
                        COALESCE(da.Marca, '') AS Marca,
                        COALESCE(da.Modelo, '') AS Modelo,
                        COALESCE(da.`Año`, '') AS Anio,
                        COALESCE(da.Color, '') AS Color,
                        COALESCE(da.Placas, '') AS Placas,
                        COALESCE(da.VIN, '') AS VIN,
                        COALESCE(da.Observaciones, '') AS Observaciones,
                        COALESCE(da.Prestamo, 0) AS DetPrestamo
                    FROM empeno e
                    INNER JOIN detallesempenoautos da ON da.IDEmpeno = e.ID
                    LEFT JOIN clientes c ON c.ID = e.IDCliente
                    WHERE e.Cancelado = 0
                      AND e.Pagado = 0
                      AND e.Almoneda = 0
                      AND e.Destino = 0
                    ORDER BY e.NumContrato ASC, da.ID ASC
                ");

                $contratosSet = [];
                $branchStats = [
                    'id_valora_mas' => $idValora,
                    'nombre' => $sucNombre,
                    'contratos' => 0,
                    'prendas' => 0,
                    'vigentes' => 0,
                    'vencidos' => 0,
                    'peso_total' => 0.0,
                    'peso_neto' => 0.0,
                    'prestamo' => 0.0,
                    'avaluo' => 0.0,
                ];

                $branchItems = [];

                foreach ($regularRows as $row) {
                    $contratosSet[(int) $row->IDEmpeno] = true;
                    $vence = (string) ($row->Vencimiento ?? '');
                    $estatus = ($vence !== '' && $vence < $hoy) ? 'Vencido' : 'Vigente';
                    $pesoTotal = (float) $row->PesoTotal;
                    $pesoPiedras = (float) $row->PesoPiedras;
                    $pesoNeto = max(0.0, $pesoTotal - $pesoPiedras);
                    $prestamo = (float) $row->Prestamo;
                    $avaluo = (float) $row->Avaluo;
                    $familia = $this->resolveFamilia((int) $row->EmpSerie, (string) $row->TipoNombre);

                    $descParts = array_filter([
                        trim(((int) $row->Cantidad) . ' ' . trim((string) $row->Articulo)),
                        trim((string) $row->Hechura) !== '' ? 'ESTADO: ' . trim((string) $row->Hechura) : '',
                        trim((string) $row->Marca) !== '' ? 'MARCA: ' . trim((string) $row->Marca) : '',
                        trim((string) $row->Modelo) !== '' ? 'MODELO: ' . trim((string) $row->Modelo) : '',
                        trim((string) $row->NoSerie) !== '' ? 'NO. SERIE: ' . trim((string) $row->NoSerie) : '',
                        trim((string) $row->Tamano) !== '' ? 'TAMAÑO: ' . trim((string) $row->Tamano) : '',
                        trim((string) $row->Color) !== '' ? 'COLOR: ' . trim((string) $row->Color) : '',
                        trim((string) $row->Observaciones),
                    ]);

                    $branchItems[] = [
                        'sucursal' => $sucNombre,
                        'contrato' => (int) $row->NumContrato,
                        'folio' => (string) $row->Folio,
                        'fecha' => (string) ($row->Fecha ?? ''),
                        'vence' => $vence,
                        'estatus' => $estatus,
                        'cliente' => trim((string) $row->Cliente) ?: 'Sin cliente',
                        'tipo_tasa' => (string) ($row->TipoTasa ?? ''),
                        'familia' => $familia,
                        'tipo_prenda' => (string) $row->TipoNombre,
                        'codigo' => (string) $row->Codigo,
                        'cantidad' => (int) $row->Cantidad,
                        'articulo' => trim((string) $row->Articulo),
                        'hechura' => trim((string) $row->Hechura),
                        'marca' => trim((string) $row->Marca),
                        'modelo' => trim((string) $row->Modelo),
                        'no_serie' => trim((string) $row->NoSerie),
                        'tamano' => trim((string) $row->Tamano),
                        'color' => trim((string) $row->Color),
                        'descripcion' => implode(' ', $descParts),
                        'kilates' => trim((string) $row->KilatesDesc),
                        'peso_total' => round($pesoTotal, 3),
                        'peso_piedras' => round($pesoPiedras, 3),
                        'peso_neto' => round($pesoNeto, 3),
                        'prestamo' => round($prestamo, 2),
                        'avaluo' => round($avaluo, 2),
                        'ubicacion' => trim((string) ($row->DetUbicacion ?: $row->EmpUbicacion ?: '')),
                        '_sort_id' => (int) $row->IDDetalle,
                    ];

                    $branchStats['prendas']++;
                    if ($estatus === 'Vencido') {
                        $branchStats['vencidos']++;
                    } else {
                        $branchStats['vigentes']++;
                    }
                    $branchStats['peso_total'] += $pesoTotal;
                    $branchStats['peso_neto'] += $pesoNeto;
                    $branchStats['prestamo'] += $prestamo;
                    $branchStats['avaluo'] += $avaluo;
                }

                foreach ($autoRows as $row) {
                    $contratosSet[(int) $row->IDEmpeno] = true;
                    $vence = (string) ($row->Vencimiento ?? '');
                    $estatus = ($vence !== '' && $vence < $hoy) ? 'Vencido' : 'Vigente';
                    $prestamo = (float) ($row->DetPrestamo > 0 ? $row->DetPrestamo : $row->EmpPrestamo);
                    $avaluo = (float) $row->EmpAvaluo;
                    $articulo = trim((string) ($row->MarcayModelo ?: ($row->Marca . ' ' . $row->Modelo)));

                    $descParts = array_filter([
                        '1 AUTO ' . $articulo,
                        trim((string) $row->Anio) !== '' ? 'AÑO: ' . trim((string) $row->Anio) : '',
                        trim((string) $row->Color) !== '' ? 'COLOR: ' . trim((string) $row->Color) : '',
                        trim((string) $row->Placas) !== '' ? 'PLACAS: ' . trim((string) $row->Placas) : '',
                        trim((string) $row->VIN) !== '' ? 'VIN: ' . trim((string) $row->VIN) : '',
                        trim((string) $row->Observaciones),
                    ]);

                    $branchItems[] = [
                        'sucursal' => $sucNombre,
                        'contrato' => (int) $row->NumContrato,
                        'folio' => (string) $row->Folio,
                        'fecha' => (string) ($row->Fecha ?? ''),
                        'vence' => $vence,
                        'estatus' => $estatus,
                        'cliente' => trim((string) $row->Cliente) ?: 'Sin cliente',
                        'tipo_tasa' => (string) ($row->TipoTasa ?? ''),
                        'familia' => 'Autos',
                        'tipo_prenda' => 'AUTO',
                        'codigo' => (string) $row->Codigo,
                        'cantidad' => 1,
                        'articulo' => $articulo ?: 'VEHICULO',
                        'hechura' => '',
                        'marca' => trim((string) $row->Marca),
                        'modelo' => trim((string) $row->Modelo),
                        'no_serie' => trim((string) $row->VIN),
                        'tamano' => (string) $row->Anio,
                        'color' => trim((string) $row->Color),
                        'descripcion' => implode(' ', $descParts),
                        'kilates' => '',
                        'peso_total' => 0.0,
                        'peso_piedras' => 0.0,
                        'peso_neto' => 0.0,
                        'prestamo' => round($prestamo, 2),
                        'avaluo' => round($avaluo, 2),
                        'ubicacion' => trim((string) ($row->EmpUbicacion ?? '')),
                        '_sort_id' => (int) $row->IDDetalle,
                    ];

                    $branchStats['prendas']++;
                    if ($estatus === 'Vencido') {
                        $branchStats['vencidos']++;
                    } else {
                        $branchStats['vigentes']++;
                    }
                    $branchStats['prestamo'] += $prestamo;
                    $branchStats['avaluo'] += $avaluo;
                }

                // Ordenar por NumContrato ASC (igual que Reporte Depositaría oficial de MySonda)
                usort($branchItems, fn($a, $b) => ($a['contrato'] <=> $b['contrato']) ?: ($a['_sort_id'] <=> $b['_sort_id']));
                foreach ($branchItems as &$bi) {
                    unset($bi['_sort_id']);
                }
                unset($bi);

                $branchStats['contratos'] = count($contratosSet);
                $branchStats['peso_total'] = round($branchStats['peso_total'], 3);
                $branchStats['peso_neto'] = round($branchStats['peso_neto'], 3);
                $branchStats['prestamo'] = round($branchStats['prestamo'], 2);
                $branchStats['avaluo'] = round($branchStats['avaluo'], 2);

                $porSucursal[] = $branchStats;
                array_push($items, ...$branchItems);
            } catch (\Throwable $e) {
                Log::error("Error consultando Depositaría MySonda {$dbName}: " . $e->getMessage());
                $errores[] = [
                    'sucursal' => $sucNombre,
                    'db' => $dbName,
                    'error' => $e->getMessage(),
                ];
            } finally {
                DB::disconnect($connName);
            }
        }

        return [
            'generado_en' => now()->format('Y-m-d H:i:s'),
            'total_prendas' => count($items),
            'por_sucursal' => $porSucursal,
            'items' => $items,
            'errores' => $errores,
        ];
    }

    /**
     * Genera el Reporte de Existencias en Vitrina (artículos disponibles en piso de venta:
     * detallesentradainventario donde TipoSalida = 0, Cantidad > 0 y entradainventario.Cancelado = 0).
     */
    public function getVitrinaReport(Collection $sucursales): array
    {
        $items = [];
        $porSucursal = [];
        $errores = [];
        $baseConfig = Config::get('database.connections.mysql');

        foreach ($sucursales as $sucursal) {
            $idValora = (int) $sucursal->id_valora_mas;
            $sucNombre = trim((string) $sucursal->nombre);
            $dbName = 'sistema_prendario_' . $idValora;
            $connName = 'mysonda_vit_' . $idValora;

            try {
                $cfg = $baseConfig;
                $cfg['database'] = $dbName;
                Config::set("database.connections.{$connName}", $cfg);
                DB::purge($connName);

                $conn = DB::connection($connName);

                $rows = $conn->select("
                    SELECT
                        dei.ID,
                        COALESCE(e.NumContrato, dei.FolioOriginal, 0) AS NumContrato,
                        COALESCE(dei.Codigo, '') AS Codigo,
                        DATE_FORMAT(ei.Fecha, '%Y-%m-%d') AS FechaEntrada,
                        COALESCE(DATEDIFF(CURDATE(), DATE(ei.Fecha)), 0) AS DiasInv,
                        dei.TipoEntrada,
                        COALESCE(dei.Descripcion, '') AS Articulo,
                        COALESCE(dei.Observaciones, '') AS Observaciones,
                        COALESCE(dei.Marca, '') AS Marca,
                        COALESCE(dei.Modelo, '') AS Modelo,
                        COALESCE(dei.Serie, '') AS Serie,
                        COALESCE(dei.Peso, 0) AS Peso,
                        COALESCE(dei.Kilates, 0) AS KilatesId,
                        TRIM(COALESCE(k.Descripcion, '')) AS KilatesDesc,
                        COALESCE(dei.Cantidad, 0) AS Existencia,
                        COALESCE(dei.Costo, 0) AS Costo,
                        COALESCE(dei.Precio, 0) AS Precio,
                        COALESCE(dei.PrecioVitrina, 0) AS PrecioVitrina,
                        COALESCE(dei.Ubicacion, '') AS Ubicacion,
                        COALESCE(t.Descripcion, '') AS TipoNombre
                    FROM detallesentradainventario dei
                    INNER JOIN entradainventario ei ON ei.ID = dei.IDEntrada
                    LEFT JOIN empeno e ON e.ID = dei.IDEmpeno
                    LEFT JOIN kilatajes k ON k.Clave = dei.Kilates
                    LEFT JOIN tipo t ON t.ID = dei.Tipo
                    WHERE ei.Cancelado = 0
                      AND dei.TipoSalida = 0
                      AND dei.Cantidad > 0
                    ORDER BY
                        CASE WHEN COALESCE(e.NumContrato, dei.FolioOriginal, 0) = 0 THEN 1 ELSE 0 END ASC,
                        COALESCE(e.NumContrato, dei.FolioOriginal, 0) ASC,
                        dei.Codigo ASC,
                        dei.ID ASC
                ");

                $branchStats = [
                    'id_valora_mas' => $idValora,
                    'nombre' => $sucNombre,
                    'articulos' => 0,
                    'existencias' => 0,
                    'almoneda' => 0,
                    'dotacion_traspaso' => 0,
                    'compras' => 0,
                    'peso_total' => 0.0,
                    'costo' => 0.0,
                    'precio' => 0.0,
                    'precio_vitrina_total' => 0.0,
                ];

                foreach ($rows as $row) {
                    $exis = (int) $row->Existencia;
                    $peso = (float) $row->Peso;
                    $costo = (float) $row->Costo;
                    $precio = (float) $row->Precio;
                    $precioV = (float) ($row->PrecioVitrina > 0 ? $row->PrecioVitrina : $row->Precio);
                    $totalPrecioV = $exis * $precioV;
                    $familia = $this->resolveFamiliaFromTipo((string) $row->TipoNombre, (int) $row->KilatesId);

                    $tipoEntrada = (int) $row->TipoEntrada;
                    $origenLabel = match ($tipoEntrada) {
                        4 => 'Almoneda',
                        2 => 'Dotación / Traspaso',
                        3 => 'Compra',
                        default => 'Otro (' . $tipoEntrada . ')',
                    };

                    $descFull = trim(implode(' ', array_filter([
                        trim((string) $row->Codigo),
                        trim((string) $row->Articulo),
                        trim((string) $row->Observaciones),
                    ])));

                    $items[] = [
                        'sucursal' => $sucNombre,
                        'contrato' => (int) $row->NumContrato > 0 ? (int) $row->NumContrato : '',
                        'codigo' => trim((string) $row->Codigo),
                        'fecha_entrada' => (string) ($row->FechaEntrada ?? ''),
                        'origen' => $origenLabel,
                        'familia' => $familia,
                        'tipo_prenda' => trim((string) $row->TipoNombre),
                        'descripcion' => $descFull,
                        'marca' => trim((string) $row->Marca),
                        'modelo' => trim((string) $row->Modelo),
                        'serie' => trim((string) $row->Serie),
                        'peso' => round($peso, 3),
                        'kilates' => trim((string) $row->KilatesDesc),
                        'existencia' => $exis,
                        'costo' => round($costo, 2),
                        'precio' => round($precio, 2),
                        'precio_vitrina' => round($precioV, 2),
                        'total_precio_vitrina' => round($totalPrecioV, 2),
                        'dias_inv' => max(0, (int) $row->DiasInv),
                        'ubicacion' => trim((string) $row->Ubicacion),
                    ];

                    $branchStats['articulos']++;
                    $branchStats['existencias'] += $exis;
                    if ($tipoEntrada === 4) {
                        $branchStats['almoneda']++;
                    } elseif ($tipoEntrada === 2) {
                        $branchStats['dotacion_traspaso']++;
                    } elseif ($tipoEntrada === 3) {
                        $branchStats['compras']++;
                    }
                    $branchStats['peso_total'] += $peso;
                    $branchStats['costo'] += $costo;
                    $branchStats['precio'] += $precio;
                    $branchStats['precio_vitrina_total'] += $totalPrecioV;
                }

                $branchStats['peso_total'] = round($branchStats['peso_total'], 3);
                $branchStats['costo'] = round($branchStats['costo'], 2);
                $branchStats['precio'] = round($branchStats['precio'], 2);
                $branchStats['precio_vitrina_total'] = round($branchStats['precio_vitrina_total'], 2);

                $porSucursal[] = $branchStats;
            } catch (\Throwable $e) {
                Log::error("Error consultando Vitrina MySonda {$dbName}: " . $e->getMessage());
                $errores[] = [
                    'sucursal' => $sucNombre,
                    'db' => $dbName,
                    'error' => $e->getMessage(),
                ];
            } finally {
                DB::disconnect($connName);
            }
        }

        return [
            'generado_en' => now()->format('Y-m-d H:i:s'),
            'total_articulos' => count($items),
            'por_sucursal' => $porSucursal,
            'items' => $items,
            'errores' => $errores,
        ];
    }

    /**
     * Carga detallesempeno agregados SOLO para los IDEmpeno solicitados (evita full-table scan).
     */
    private function loadDetallesEmpenoByIds($conn, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) {
            return [];
        }

        $map = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $rows = $conn->select("
                SELECT
                    de.IDEmpeno,
                    COUNT(*) AS NumPrendas,
                    SUM(COALESCE(de.Peso, 0)) AS PesoTotal,
                    GROUP_CONCAT(DISTINCT COALESCE(de.Articulo, '') SEPARATOR ' | ') AS Articulos,
                    GROUP_CONCAT(DISTINCT COALESCE(t.Descripcion, '') SEPARATOR ', ') AS Tipos
                FROM detallesempeno de
                LEFT JOIN tipo t ON t.ID = de.Tipo
                WHERE de.IDEmpeno IN ({$placeholders})
                GROUP BY de.IDEmpeno
            ", $chunk);

            foreach ($rows as $row) {
                $map[(int) $row->IDEmpeno] = $row;
            }
        }

        return $map;
    }

    /**
     * Carga detallesventas agregados SOLO para los IDVenta solicitados.
     */
    private function loadDetallesVentaByIds($conn, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) {
            return [];
        }

        $map = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $rows = $conn->select("
                SELECT
                    IDVenta,
                    COUNT(*) AS NumPrendas,
                    SUM(COALESCE(Peso, 0)) AS PesoTotal,
                    SUM(COALESCE(Costo, 0)) AS CostoTotal,
                    SUM(COALESCE(Precio, 0)) AS PrecioTotal,
                    GROUP_CONCAT(DISTINCT COALESCE(Articulo, '') SEPARATOR ' | ') AS Articulos
                FROM detallesventas
                WHERE IDVenta IN ({$placeholders})
                GROUP BY IDVenta
            ", $chunk);

            foreach ($rows as $row) {
                $map[(int) $row->IDVenta] = $row;
            }
        }

        return $map;
    }

    /**
     * Carga suma de abonos SOLO para los IDVenta solicitados.
     */
    private function loadTotalAbonosByVentaIds($conn, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) {
            return [];
        }

        $map = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $rows = $conn->select("
                SELECT IDVenta, SUM(Importe) AS TotalAbonado
                FROM abonos
                WHERE Cancelado = 0 AND IDVenta IN ({$placeholders})
                GROUP BY IDVenta
            ", $chunk);

            foreach ($rows as $row) {
                $map[(int) $row->IDVenta] = (float) $row->TotalAbonado;
            }
        }

        return $map;
    }

    private function queryBranch($conn, Sucursal $sucursal, string $dStart, string $dEnd, string $dtStart, string $dtEnd): array
    {
        $sucNombre = trim((string) $sucursal->nombre);
        $sucId = (int) $sucursal->id_valora_mas;
        $r = $this->emptyResumen();

        $detalles = [
            'unificado' => [],
            'empenos' => [],
            'refrendos' => [],
            'desempenos' => [],
            'ventas' => [],
            'apartados_liquidados' => [],
            'abonos' => [],
            'otros' => [],
            'auxiliar' => [],
        ];

        // 1. EMPEÑOS (Origen = 1, Cancelado = 0, Fecha en rango)
        $empenosRows = $conn->select("
            SELECT
                e.ID, e.Fecha, e.NumContrato, e.Folio, e.Prestamo, e.Avaluo, e.Serie,
                e.Valuador, e.Notas,
                TRIM(CONCAT(COALESCE(c.Nombre, ''), ' ', COALESCE(c.Apellido, ''))) AS Cliente
            FROM empeno e
            LEFT JOIN clientes c ON c.ID = e.IDCliente
            WHERE e.Cancelado = 0
              AND e.Origen = 1
              AND e.Fecha BETWEEN ? AND ?
            ORDER BY e.Fecha DESC
        ", [$dtStart, $dtEnd]);

        // 2. REFRENDOS (Destino = 2) y DESEMPEÑOS (Destino = 3)
        $movEmpenoRows = $conn->select("
            SELECT
                e.ID, e.FechaMovimiento, e.NumContrato, e.Folio, e.Destino, e.Serie,
                e.Prestamo, e.Pago, e.Intereses, e.ImporteAlmacenaje, e.ImporteSeguro,
                e.ImporteMoratorios, e.ImporteOtros, e.Descuento, e.ImporteIva,
                e.Efectivo, e.ImporteTarjeta,
                TRIM(CONCAT(COALESCE(c.Nombre, ''), ' ', COALESCE(c.Apellido, ''))) AS Cliente
            FROM empeno e
            LEFT JOIN clientes c ON c.ID = e.IDCliente
            WHERE e.Cancelado = 0
              AND e.Pagado = 1
              AND e.Destino IN (2, 3)
              AND e.FechaMovimiento BETWEEN ? AND ?
            ORDER BY e.FechaMovimiento DESC
        ", [$dtStart, $dtEnd]);

        // Traer detallesempeno en 1 sola consulta filtrada por los IDs encontrados
        $empenoIds = array_merge(
            array_map(fn($x) => (int) $x->ID, $empenosRows),
            array_map(fn($x) => (int) $x->ID, $movEmpenoRows)
        );
        $detEmpMap = $this->loadDetallesEmpenoByIds($conn, $empenoIds);

        foreach ($empenosRows as $row) {
            $det = $detEmpMap[(int) $row->ID] ?? null;
            $tipos = (string) ($det->Tipos ?? '');
            $articulos = (string) ($det->Articulos ?? '');
            $prendas = (int) ($det->NumPrendas ?? 1);
            $pesoTotal = (float) ($det->PesoTotal ?? 0);

            $familia = $this->resolveFamilia((int) $row->Serie, $tipos);
            $prestamo = (float) $row->Prestamo;
            $avaluo = (float) $row->Avaluo;

            $r['empenos']['contratos']++;
            $r['empenos']['prendas'] += $prendas;
            $r['empenos']['prestamo'] += $prestamo;
            $r['empenos']['avaluo'] += $avaluo;
            $r['familias_empenos'][$familia] += $prestamo;

            $item = [
                'sucursal' => $sucNombre,
                'sucursal_id' => $sucId,
                'id' => (int) $row->ID,
                'fecha' => (string) $row->Fecha,
                'contrato' => (string) $row->NumContrato,
                'folio' => (string) $row->Folio,
                'cliente' => trim((string) $row->Cliente) ?: 'Sin cliente',
                'familia' => $familia,
                'prendas' => $prendas,
                'articulos' => $articulos,
                'peso' => round($pesoTotal, 3),
                'avaluo' => round($avaluo, 2),
                'prestamo' => round($prestamo, 2),
                'valuador' => (string) ($row->Valuador ?? ''),
            ];
            $detalles['empenos'][] = $item;
            $detalles['unificado'][] = [
                'fecha' => $item['fecha'],
                'sucursal' => $sucNombre,
                'tipo' => 'EMPEÑO',
                'badge' => 'primary',
                'folio' => "C-{$item['contrato']} / F-{$item['folio']}",
                'cliente_concepto' => $item['cliente'],
                'detalle' => trim("{$familia}: {$item['articulos']}", ': '),
                'flujo' => 'SALIDA',
                'prestamo' => $item['prestamo'],
                'intereses' => 0.0,
                'iva' => 0.0,
                'descuento' => 0.0,
                'importe' => $item['prestamo'],
                'metodo' => 'Efectivo',
            ];
        }

        foreach ($movEmpenoRows as $row) {
            $det = $detEmpMap[(int) $row->ID] ?? null;
            $tipos = (string) ($det->Tipos ?? '');
            $articulos = (string) ($det->Articulos ?? '');
            $prendas = (int) ($det->NumPrendas ?? 1);

            $destino = (int) $row->Destino;
            $familia = $this->resolveFamilia((int) $row->Serie, $tipos);
            $prestamo = (float) $row->Prestamo;
            $pagoCapital = (float) $row->Pago;
            $intereses = (float) $row->Intereses
                + (float) $row->ImporteAlmacenaje
                + (float) $row->ImporteSeguro
                + (float) $row->ImporteMoratorios
                + (float) $row->ImporteOtros;
            $descuento = (float) $row->Descuento;
            $iva = (float) $row->ImporteIva;
            $tarjeta = (float) $row->ImporteTarjeta;

            if ($destino === 2) {
                $totalCobrado = max(0, $pagoCapital + $intereses - $descuento + $iva);
                $r['refrendos']['contratos']++;
                $r['refrendos']['prendas'] += $prendas;
                $r['refrendos']['prestamo'] += $prestamo;
                $r['refrendos']['pago_cuenta'] += $pagoCapital;
                $r['refrendos']['intereses'] += $intereses;
                $r['refrendos']['descuentos'] += $descuento;
                $r['refrendos']['iva'] += $iva;
                $r['refrendos']['total_cobrado'] += $totalCobrado;

                $item = [
                    'sucursal' => $sucNombre,
                    'sucursal_id' => $sucId,
                    'id' => (int) $row->ID,
                    'fecha' => (string) $row->FechaMovimiento,
                    'contrato' => (string) $row->NumContrato,
                    'folio' => (string) $row->Folio,
                    'cliente' => trim((string) $row->Cliente) ?: 'Sin cliente',
                    'familia' => $familia,
                    'prendas' => $prendas,
                    'articulos' => $articulos,
                    'prestamo' => round($prestamo, 2),
                    'pago_cuenta' => round($pagoCapital, 2),
                    'intereses' => round($intereses, 2),
                    'descuento' => round($descuento, 2),
                    'iva' => round($iva, 2),
                    'total' => round($totalCobrado, 2),
                    'tarjeta' => round($tarjeta, 2),
                ];
                $detalles['refrendos'][] = $item;
                $detalles['unificado'][] = [
                    'fecha' => $item['fecha'],
                    'sucursal' => $sucNombre,
                    'tipo' => 'REFRENDO',
                    'badge' => 'info',
                    'folio' => "C-{$item['contrato']} / F-{$item['folio']}",
                    'cliente_concepto' => $item['cliente'],
                    'detalle' => trim("{$familia}: {$item['articulos']}", ': '),
                    'flujo' => 'ENTRADA',
                    'prestamo' => $item['prestamo'],
                    'intereses' => $item['intereses'],
                    'iva' => $item['iva'],
                    'descuento' => $item['descuento'],
                    'importe' => $item['total'],
                    'metodo' => $tarjeta > 0 ? 'Tarjeta / Mixto' : 'Efectivo',
                ];
            } else {
                $totalCobrado = max(0, $prestamo + $intereses - $descuento + $iva);
                $r['desempenos']['contratos']++;
                $r['desempenos']['prendas'] += $prendas;
                $r['desempenos']['prestamo'] += $prestamo;
                $r['desempenos']['intereses'] += $intereses;
                $r['desempenos']['descuentos'] += $descuento;
                $r['desempenos']['iva'] += $iva;
                $r['desempenos']['total_cobrado'] += $totalCobrado;

                $item = [
                    'sucursal' => $sucNombre,
                    'sucursal_id' => $sucId,
                    'id' => (int) $row->ID,
                    'fecha' => (string) $row->FechaMovimiento,
                    'contrato' => (string) $row->NumContrato,
                    'folio' => (string) $row->Folio,
                    'cliente' => trim((string) $row->Cliente) ?: 'Sin cliente',
                    'familia' => $familia,
                    'prendas' => $prendas,
                    'articulos' => $articulos,
                    'prestamo' => round($prestamo, 2),
                    'intereses' => round($intereses, 2),
                    'descuento' => round($descuento, 2),
                    'iva' => round($iva, 2),
                    'total' => round($totalCobrado, 2),
                    'tarjeta' => round($tarjeta, 2),
                ];
                $detalles['desempenos'][] = $item;
                $detalles['unificado'][] = [
                    'fecha' => $item['fecha'],
                    'sucursal' => $sucNombre,
                    'tipo' => 'DESEMPEÑO',
                    'badge' => 'success',
                    'folio' => "C-{$item['contrato']} / F-{$item['folio']}",
                    'cliente_concepto' => $item['cliente'],
                    'detalle' => trim("{$familia}: {$item['articulos']}", ': '),
                    'flujo' => 'ENTRADA',
                    'prestamo' => $item['prestamo'],
                    'intereses' => $item['intereses'],
                    'iva' => $item['iva'],
                    'descuento' => $item['descuento'],
                    'importe' => $item['total'],
                    'metodo' => $tarjeta > 0 ? 'Tarjeta / Mixto' : 'Efectivo',
                ];
            }
        }

        // 3. VENTA PRENDAS (Apartado = 0, Pagado = 1, Cancelado = 0)
        // Nota: MySonda guarda el importe real cobrado (ya con descuentos Flash Sale / autorizados / puntos)
        // en ventas.Total, mientras detallesventas.Precio conserva el precio de vitrina/lista.
        $ventasRows = $conn->select("
            SELECT
                v.ID, v.Fecha, v.Folio, v.Total, v.Descuento, v.ImporteIVA, v.Efectivo, v.Tarjeta,
                TRIM(CONCAT(COALESCE(c.Nombre, ''), ' ', COALESCE(c.Apellido, ''))) AS Cliente,
                dv.Codigo, dv.Articulo, dv.Peso, dv.Kilates, dv.Costo, dv.Precio, dv.PrecioVitrina,
                dv.ImporteDescuento, COALESCE(t.Descripcion, '') AS TipoNombre
            FROM ventas v
            INNER JOIN detallesventas dv ON dv.IDVenta = v.ID
            LEFT JOIN clientes c ON c.ID = v.IDCliente
            LEFT JOIN detallesentradainventario dei ON dei.ID = dv.IDArticulo
            LEFT JOIN tipo t ON t.ID = dei.Tipo
            WHERE v.Cancelado = 0
              AND v.Apartado = 0
              AND v.Pagado = 1
              AND COALESCE(dv.Devolucion, 0) = 0
              AND v.Fecha BETWEEN ? AND ?
            ORDER BY v.Fecha DESC, dv.ID ASC
        ", [$dtStart, $dtEnd]);

        // Precalcular suma de precios de lista por ticket (v.ID) para prorratear v.Total al centavo
        $ticketMeta = [];
        foreach ($ventasRows as $row) {
            $vid = (int) $row->ID;
            if (!isset($ticketMeta[$vid])) {
                $ticketMeta[$vid] = [
                    'total' => (float) $row->Total,
                    'sum_precio' => 0.0,
                    'count' => 0,
                    'seen' => 0,
                    'allocated' => 0.0,
                ];
            }
            $ticketMeta[$vid]['sum_precio'] += (float) ($row->Precio ?: $row->PrecioVitrina ?: 0);
            $ticketMeta[$vid]['count']++;
        }

        foreach ($ventasRows as $row) {
            $vid = (int) $row->ID;
            $meta = &$ticketMeta[$vid];
            $meta['seen']++;

            $costo = (float) $row->Costo;
            $precioBase = (float) ($row->Precio ?: $row->PrecioVitrina ?: 0);
            $precioVitrina = (float) ($row->PrecioVitrina ?: $row->Precio ?: 0);

            if ($meta['count'] === 1) {
                $ventaNeta = $meta['total'];
            } elseif ($meta['seen'] === $meta['count']) {
                // Última prenda del ticket absorbe cualquier diferencia de redondeo de 0.01
                $ventaNeta = round($meta['total'] - $meta['allocated'], 2);
            } elseif ($meta['sum_precio'] > 0) {
                $ventaNeta = round($meta['total'] * ($precioBase / $meta['sum_precio']), 2);
                $meta['allocated'] += $ventaNeta;
            } else {
                $ventaNeta = round($meta['total'] / $meta['count'], 2);
                $meta['allocated'] += $ventaNeta;
            }

            $descuento = max(0.0, $precioVitrina - $ventaNeta);
            $peso = (float) $row->Peso;
            $utilidad = $ventaNeta - $costo;
            $familia = $this->resolveFamiliaFromTipo((string) $row->TipoNombre, (int) $row->Kilates);

            $r['venta_prendas']['prendas']++;
            $r['venta_prendas']['peso'] += $peso;
            $r['venta_prendas']['prestamo'] += $costo;
            $r['venta_prendas']['avaluo'] += $precioVitrina;
            $r['venta_prendas']['descuentos'] += $descuento;
            $r['venta_prendas']['ventas'] += $ventaNeta;
            $r['venta_prendas']['utilidad'] += $utilidad;
            $r['familias_ventas'][$familia] += $ventaNeta;

            $item = [
                'sucursal' => $sucNombre,
                'sucursal_id' => $sucId,
                'id' => (int) $row->ID,
                'fecha' => (string) $row->Fecha,
                'folio' => (string) $row->Folio,
                'cliente' => trim((string) $row->Cliente) ?: 'Público General',
                'codigo' => (string) $row->Codigo,
                'articulo' => (string) $row->Articulo,
                'familia' => $familia,
                'peso' => round($peso, 3),
                'prestamo' => round($costo, 2),
                'avaluo' => round($precioVitrina, 2),
                'descuento' => round($descuento, 2),
                'venta' => round($ventaNeta, 2),
                'utilidad' => round($utilidad, 2),
                'efectivo' => round((float) $row->Efectivo, 2),
                'tarjeta' => round((float) $row->Tarjeta, 2),
            ];
            $detalles['ventas'][] = $item;
            $detalles['unificado'][] = [
                'fecha' => $item['fecha'],
                'sucursal' => $sucNombre,
                'tipo' => 'VENTA PRENDA',
                'badge' => 'warning',
                'folio' => "V-{$item['folio']}",
                'cliente_concepto' => $item['cliente'],
                'detalle' => trim("{$familia}: {$item['articulo']} ({$item['codigo']})", ': '),
                'flujo' => 'ENTRADA',
                'prestamo' => $item['prestamo'],
                'intereses' => 0.0,
                'iva' => 0.0,
                'descuento' => $item['descuento'],
                'importe' => $item['venta'],
                'metodo' => $item['tarjeta'] > 0 ? 'Tarjeta / Mixto' : 'Efectivo',
            ];
        }

        // 4. APARTADOS LIQUIDADOS y 5. ABONOS / APARTADOS (sin subqueries globales)
        $apLiqRows = $conn->select("
            SELECT
                v.ID, v.Fecha AS FechaAlta, v.FechaMovimiento, v.Folio, v.Total, v.Descuento,
                TRIM(CONCAT(COALESCE(c.Nombre, ''), ' ', COALESCE(c.Apellido, ''))) AS Cliente
            FROM ventas v
            LEFT JOIN clientes c ON c.ID = v.IDCliente
            WHERE v.Cancelado = 0
              AND v.Apartado = 1
              AND v.Pagado = 1
              AND v.FechaMovimiento BETWEEN ? AND ?
            ORDER BY v.FechaMovimiento DESC
        ", [$dtStart, $dtEnd]);

        $abonosRows = $conn->select("
            SELECT
                a.ID, a.IDVenta, a.Fecha, a.FolioAbonos, a.Importe, a.Efectivo, a.Tarjeta, a.Saldo,
                v.Folio AS FolioVenta,
                TRIM(CONCAT(COALESCE(c.Nombre, ''), ' ', COALESCE(c.Apellido, ''))) AS Cliente
            FROM abonos a
            INNER JOIN ventas v ON v.ID = a.IDVenta
            LEFT JOIN clientes c ON c.ID = v.IDCliente
            WHERE a.Cancelado = 0
              AND v.Apartado = 1
              AND a.Fecha BETWEEN ? AND ?
            ORDER BY a.Fecha DESC
        ", [$dtStart, $dtEnd]);

        $ventaIds = array_merge(
            array_map(fn($x) => (int) $x->ID, $apLiqRows),
            array_map(fn($x) => (int) $x->IDVenta, $abonosRows)
        );
        $detVentaMap = $this->loadDetallesVentaByIds($conn, $ventaIds);
        $totAbonosMap = $this->loadTotalAbonosByVentaIds($conn, array_map(fn($x) => (int) $x->ID, $apLiqRows));

        foreach ($apLiqRows as $row) {
            $det = $detVentaMap[(int) $row->ID] ?? null;
            $prendas = (int) ($det->NumPrendas ?? 0);
            $peso = (float) ($det->PesoTotal ?? 0);
            $costo = (float) ($det->CostoTotal ?? 0);
            $precio = (float) ($det->PrecioTotal ?? 0);
            $articulos = (string) ($det->Articulos ?? '');
            $abonado = $totAbonosMap[(int) $row->ID] ?? (float) $row->Total;

            $r['apartados_liquidados']['prendas'] += $prendas;
            $r['apartados_liquidados']['peso'] += $peso;
            $r['apartados_liquidados']['prestamo'] += $costo;
            $r['apartados_liquidados']['precio'] += $precio;
            $r['apartados_liquidados']['abonado'] += $abonado;

            $detalles['apartados_liquidados'][] = [
                'sucursal' => $sucNombre,
                'sucursal_id' => $sucId,
                'id' => (int) $row->ID,
                'fecha' => (string) $row->FechaMovimiento,
                'fecha_alta' => (string) $row->FechaAlta,
                'folio' => (string) $row->Folio,
                'cliente' => trim((string) $row->Cliente) ?: 'Sin cliente',
                'prendas' => $prendas,
                'articulos' => $articulos,
                'peso' => round($peso, 3),
                'prestamo' => round($costo, 2),
                'precio' => round($precio, 2),
                'abonado' => round($abonado, 2),
            ];
        }

        foreach ($abonosRows as $row) {
            $det = $detVentaMap[(int) $row->IDVenta] ?? null;
            $prendas = (int) ($det->NumPrendas ?? 1);
            $peso = (float) ($det->PesoTotal ?? 0);
            $costo = (float) ($det->CostoTotal ?? 0);
            $precio = (float) ($det->PrecioTotal ?? 0);
            $articulos = (string) ($det->Articulos ?? '');

            $importe = (float) $row->Importe;
            $r['abonos_apartados']['prendas'] += $prendas;
            $r['abonos_apartados']['peso'] += $peso;
            $r['abonos_apartados']['prestamo'] += $costo;
            $r['abonos_apartados']['precio'] += $precio;
            $r['abonos_apartados']['abonos'] += $importe;
            $r['abonos_apartados']['total'] += $importe;

            $item = [
                'sucursal' => $sucNombre,
                'sucursal_id' => $sucId,
                'id' => (int) $row->ID,
                'fecha' => (string) $row->Fecha,
                'folio_abono' => (string) $row->FolioAbonos,
                'folio_venta' => (string) $row->FolioVenta,
                'cliente' => trim((string) $row->Cliente) ?: 'Sin cliente',
                'prendas' => $prendas,
                'articulos' => $articulos,
                'peso' => round($peso, 3),
                'prestamo' => round($costo, 2),
                'precio' => round($precio, 2),
                'importe' => round($importe, 2),
                'efectivo' => round((float) $row->Efectivo, 2),
                'tarjeta' => round((float) $row->Tarjeta, 2),
                'saldo' => round((float) $row->Saldo, 2),
            ];
            $detalles['abonos'][] = $item;
            $detalles['unificado'][] = [
                'fecha' => $item['fecha'],
                'sucursal' => $sucNombre,
                'tipo' => 'ABONO APARTADO',
                'badge' => 'secondary',
                'folio' => "AB-{$item['folio_abono']} / AP-{$item['folio_venta']}",
                'cliente_concepto' => $item['cliente'],
                'detalle' => $item['articulos'] . " (Saldo: $" . number_format($item['saldo'], 2) . ")",
                'flujo' => 'ENTRADA',
                'prestamo' => $item['prestamo'],
                'intereses' => 0.0,
                'iva' => 0.0,
                'descuento' => 0.0,
                'importe' => $item['importe'],
                'metodo' => $item['tarjeta'] > 0 ? 'Tarjeta / Mixto' : 'Efectivo',
            ];
        }

        // 6. REIMPRESIONES, COMISION TARJETAS Y GASTOS
        $reimpRows = $conn->select("
            SELECT ID, Folio, Costo, Fecha, Tipo
            FROM reimpresion
            WHERE Cancelado = 0 AND Fecha BETWEEN ? AND ?
            ORDER BY Fecha DESC
        ", [$dtStart, $dtEnd]);

        foreach ($reimpRows as $row) {
            $costo = (float) $row->Costo;
            $r['reimpresiones']['cantidad']++;
            $r['reimpresiones']['importe'] += $costo;
            $r['reimpresiones']['total'] += $costo;

            $detalles['otros'][] = [
                'fecha' => (string) $row->Fecha,
                'sucursal' => $sucNombre,
                'categoria' => 'REIMPRESION',
                'folio' => (string) $row->Folio,
                'concepto' => 'Reimpresión ' . ($row->Tipo ?: 'Boleta'),
                'importe' => round($costo, 2),
                'iva' => 0.0,
                'total' => round($costo, 2),
            ];
        }

        $tarjRows = $conn->select("
            SELECT ID, Folio, Voucher, Descripcion, Fecha, Importe, ImporteComision, ImporteIvaComision, Tipo
            FROM pagostarjetas
            WHERE Cancelado = 0 AND Fecha BETWEEN ? AND ?
            ORDER BY Fecha DESC, ID DESC
        ", [$dStart, $dEnd]);

        foreach ($tarjRows as $row) {
            $imp = (float) $row->Importe;
            $com = (float) $row->ImporteComision;
            $ivaCom = (float) $row->ImporteIvaComision;
            $r['comision_tarjetas']['cantidad']++;
            $r['comision_tarjetas']['cobros_tarjeta'] += $imp;
            $r['comision_tarjetas']['importe'] += $com;
            $r['comision_tarjetas']['iva'] += $ivaCom;
            $r['comision_tarjetas']['total'] += ($com + $ivaCom);

            $detalles['otros'][] = [
                'fecha' => (string) $row->Fecha,
                'sucursal' => $sucNombre,
                'categoria' => 'PAGO TARJETA',
                'folio' => (string) $row->Folio,
                'concepto' => trim(($row->Descripcion ?: 'Pago Tarjeta') . ' ' . ($row->Tipo ?: '') . ($row->Voucher ? " (#{$row->Voucher})" : '')),
                'importe' => round($imp, 2),
                'iva' => round($ivaCom, 2),
                'total' => round($imp, 2),
            ];
        }

        $gastosRows = $conn->select("
            SELECT ID, Folio, Fecha, Concepto, Importe
            FROM gastos
            WHERE Cancelado = 0 AND Fecha BETWEEN ? AND ?
            ORDER BY Fecha DESC
        ", [$dtStart, $dtEnd]);

        foreach ($gastosRows as $row) {
            $imp = (float) $row->Importe;
            $r['gastos']['cantidad']++;
            $r['gastos']['importe'] += $imp;

            $detalles['otros'][] = [
                'fecha' => (string) $row->Fecha,
                'sucursal' => $sucNombre,
                'categoria' => 'GASTO',
                'folio' => (string) $row->Folio,
                'concepto' => (string) $row->Concepto,
                'importe' => round($imp, 2),
                'iva' => 0.0,
                'total' => round($imp, 2),
            ];
            $detalles['unificado'][] = [
                'fecha' => (string) $row->Fecha,
                'sucursal' => $sucNombre,
                'tipo' => 'GASTO',
                'badge' => 'danger',
                'folio' => "G-{$row->Folio}",
                'cliente_concepto' => (string) $row->Concepto,
                'detalle' => 'Gasto operativo de sucursal',
                'flujo' => 'SALIDA',
                'prestamo' => 0.0,
                'intereses' => 0.0,
                'iva' => 0.0,
                'descuento' => 0.0,
                'importe' => round($imp, 2),
                'metodo' => 'Efectivo',
            ];
        }

        // 7. ENTRADAS VS SALIDAS (Libro auxiliar contable + saldo inicial bóveda)
        $saldoIniRow = $conn->selectOne("
            SELECT
                COALESCE(SUM(CASE WHEN Cuenta = '110901' THEN Importe WHEN Cuenta = '110950' THEN -Importe ELSE 0 END), 0) AS saldo_boveda
            FROM auxiliar
            WHERE Cancelado = 0
              AND Fecha < ?
              AND Cuenta IN ('110901', '110950')
        ", [$dStart]);
        $saldoInicialBoveda = (float) ($saldoIniRow->saldo_boveda ?? 0);

        $auxAgg = $conn->select("
            SELECT Cuenta, SUM(Importe) AS total
            FROM auxiliar
            WHERE Cancelado = 0
              AND Fecha BETWEEN ? AND ?
              AND Cuenta IN ('110101', '110150', '110901', '110950', '199401', '199450', '200901', '200950', '650250', '130101')
            GROUP BY Cuenta
        ", [$dStart, $dEnd]);

        $cta = [];
        foreach ($auxAgg as $a) {
            $cta[(string) $a->Cuenta] = (float) $a->total;
        }

        $dotacionCaja = $cta['199401'] ?? 0.0;
        $retirosCaja = $cta['199450'] ?? 0.0;
        $entradasBoveda = $cta['110901'] ?? 0.0;
        $retirosBoveda = $cta['110950'] ?? 0.0;
        $aportacionBoveda = max(0.0, $entradasBoveda - $retirosCaja);
        $retiroBovedaExterno = max(0.0, $retirosBoveda - $dotacionCaja);
        $entradasCajaBrutas = $cta['110101'] ?? 0.0;
        $salidasCajaBrutas = $cta['110150'] ?? 0.0;
        $entradasOperativas = max(0.0, $entradasCajaBrutas - $dotacionCaja);
        $salidasOperativas = max(0.0, $salidasCajaBrutas - $retirosCaja);
        $demasias = $cta['650250'] ?? 0.0;
        $cobrosTarjeta = $r['comision_tarjetas']['cobros_tarjeta'];

        $efectivoCaja = $dotacionCaja + $entradasOperativas - $salidasOperativas - $retirosCaja;
        $efectivoBoveda = $saldoInicialBoveda + $entradasBoveda - $retirosBoveda;

        $r['flujo']['saldo_inicial_boveda'] = $saldoInicialBoveda;
        $r['flujo']['aportacion_boveda'] = $aportacionBoveda;
        $r['flujo']['retiros_boveda'] = $retiroBovedaExterno;
        $r['flujo']['dotacion_caja'] = $dotacionCaja;
        $r['flujo']['retiros_caja'] = $retirosCaja;
        $r['flujo']['cobros_tarjeta'] = $cobrosTarjeta;
        $r['flujo']['demasias'] = $demasias;
        $r['flujo']['entradas'] = $entradasOperativas;
        $r['flujo']['salidas'] = $salidasOperativas;
        $r['flujo']['efectivo_caja'] = $efectivoCaja;
        $r['flujo']['efectivo_boveda'] = $efectivoBoveda;

        // Libro Auxiliar detallado del periodo
        $auxRows = $conn->select("
            SELECT
                a.ID, a.Fecha, a.Hora, a.Movimiento, a.Folio, a.Iniciales, a.Concepto,
                a.Cuenta, COALESCE(c.Descripcion, '') AS CuentaDesc, a.Importe, a.Tipo
            FROM auxiliar a
            LEFT JOIN cuentas c ON c.Cuenta = a.Cuenta
            WHERE a.Cancelado = 0
              AND a.Fecha BETWEEN ? AND ?
            ORDER BY a.Fecha DESC, a.Hora DESC, a.ID DESC
            LIMIT 2000
        ", [$dStart, $dEnd]);

        foreach ($auxRows as $row) {
            $detalles['auxiliar'][] = [
                'sucursal' => $sucNombre,
                'fecha' => trim((string) $row->Fecha . ' ' . (string) ($row->Hora ?? '')),
                'movimiento' => (int) $row->Movimiento,
                'folio' => (string) $row->Folio,
                'iniciales' => (string) ($row->Iniciales ?? ''),
                'concepto' => (string) ($row->Concepto ?? ''),
                'cuenta' => (string) $row->Cuenta,
                'cuenta_desc' => (string) $row->CuentaDesc,
                'tipo' => ((int) $row->Tipo === 1) ? 'CARGO' : 'ABONO',
                'importe' => round((float) $row->Importe, 2),
            ];
        }

        // 8. SNAPSHOT ACTUAL DE CARTERA E INVENTARIO PISO
        $carteraRow = $conn->selectOne("
            SELECT
                COUNT(*) AS total_contratos,
                COALESCE(SUM(CASE WHEN Vencimiento >= CURDATE() THEN Prestamo ELSE 0 END), 0) AS vigente,
                COALESCE(SUM(CASE WHEN Vencimiento >= CURDATE() THEN 1 ELSE 0 END), 0) AS contratos_vigentes,
                COALESCE(SUM(CASE WHEN Vencimiento < CURDATE() THEN Prestamo ELSE 0 END), 0) AS vencida,
                COALESCE(SUM(CASE WHEN Vencimiento < CURDATE() THEN 1 ELSE 0 END), 0) AS contratos_vencidos
            FROM empeno
            WHERE Cancelado = 0 AND Pagado = 0 AND Almoneda = 0 AND Destino = 0
        ");

        $r['cartera']['contratos_vigentes'] = (int) ($carteraRow->contratos_vigentes ?? 0);
        $r['cartera']['vigente'] = (float) ($carteraRow->vigente ?? 0);
        $r['cartera']['contratos_vencidos'] = (int) ($carteraRow->contratos_vencidos ?? 0);
        $r['cartera']['vencida'] = (float) ($carteraRow->vencida ?? 0);

        $invRow = $conn->selectOne("
            SELECT
                COUNT(*) AS piezas,
                COALESCE(SUM(Costo), 0) AS costo,
                COALESCE(SUM(Precio), 0) AS precio_venta
            FROM detallesentradainventario
            WHERE TipoSalida = 0 AND Cantidad > 0
        ");

        $r['inventario_piso']['piezas'] = (int) ($invRow->piezas ?? 0);
        $r['inventario_piso']['costo'] = (float) ($invRow->costo ?? 0);
        $r['inventario_piso']['precio_venta'] = (float) ($invRow->precio_venta ?? 0);

        $this->roundResumen($r);

        return [
            'resumen' => $r,
            'detalles' => $detalles,
        ];
    }

    private function resolveFamilia(int $serie, string $tipos): string
    {
        if ($serie === 2) {
            return 'Autos';
        }
        $upper = mb_strtoupper($tipos);
        if ($serie === 1 || str_contains($upper, 'ORO') || str_contains($upper, 'PLATA')) {
            if (str_contains($upper, 'PLATA') && !str_contains($upper, 'ORO')) {
                return 'Plata';
            }
            return 'Oro';
        }
        return 'Varios';
    }

    private function resolveFamiliaFromTipo(string $tipoNombre, int $kilates): string
    {
        $upper = mb_strtoupper($tipoNombre);
        if (str_contains($upper, 'AUTO') || str_contains($upper, 'VEHIC')) {
            return 'Autos';
        }
        if (str_contains($upper, 'PLATA')) {
            return 'Plata';
        }
        if (str_contains($upper, 'ORO') || $kilates > 0) {
            return 'Oro';
        }
        return 'Varios';
    }

    private function emptyResumen(): array
    {
        return [
            'empenos' => ['contratos' => 0, 'prendas' => 0, 'prestamo' => 0.0, 'avaluo' => 0.0],
            'refrendos' => ['contratos' => 0, 'prendas' => 0, 'prestamo' => 0.0, 'pago_cuenta' => 0.0, 'intereses' => 0.0, 'descuentos' => 0.0, 'iva' => 0.0, 'total_cobrado' => 0.0],
            'desempenos' => ['contratos' => 0, 'prendas' => 0, 'prestamo' => 0.0, 'intereses' => 0.0, 'descuentos' => 0.0, 'iva' => 0.0, 'total_cobrado' => 0.0],
            'venta_prendas' => ['prendas' => 0, 'peso' => 0.0, 'prestamo' => 0.0, 'avaluo' => 0.0, 'descuentos' => 0.0, 'ventas' => 0.0, 'utilidad' => 0.0],
            'apartados_liquidados' => ['prendas' => 0, 'peso' => 0.0, 'prestamo' => 0.0, 'precio' => 0.0, 'abonado' => 0.0],
            'abonos_apartados' => ['prendas' => 0, 'peso' => 0.0, 'prestamo' => 0.0, 'precio' => 0.0, 'rematados' => 0.0, 'abonos' => 0.0, 'total' => 0.0],
            'reimpresiones' => ['cantidad' => 0, 'importe' => 0.0, 'iva' => 0.0, 'total' => 0.0],
            'comision_tarjetas' => ['cantidad' => 0, 'cobros_tarjeta' => 0.0, 'importe' => 0.0, 'iva' => 0.0, 'total' => 0.0],
            'gastos' => ['cantidad' => 0, 'importe' => 0.0],
            'flujo' => [
                'saldo_inicial_boveda' => 0.0,
                'aportacion_boveda' => 0.0,
                'retiros_boveda' => 0.0,
                'dotacion_caja' => 0.0,
                'retiros_caja' => 0.0,
                'cobros_tarjeta' => 0.0,
                'demasias' => 0.0,
                'entradas' => 0.0,
                'salidas' => 0.0,
                'efectivo_caja' => 0.0,
                'efectivo_boveda' => 0.0,
            ],
            'cartera' => ['contratos_vigentes' => 0, 'vigente' => 0.0, 'contratos_vencidos' => 0, 'vencida' => 0.0],
            'inventario_piso' => ['piezas' => 0, 'costo' => 0.0, 'precio_venta' => 0.0],
            'familias_empenos' => ['Oro' => 0.0, 'Plata' => 0.0, 'Varios' => 0.0, 'Autos' => 0.0],
            'familias_ventas' => ['Oro' => 0.0, 'Plata' => 0.0, 'Varios' => 0.0, 'Autos' => 0.0],
        ];
    }

    private function accumulateResumen(array &$target, array $source): void
    {
        foreach ($source as $section => $values) {
            foreach ($values as $k => $v) {
                $target[$section][$k] += $v;
            }
        }
    }

    private function roundResumen(array &$resumen): void
    {
        foreach ($resumen as $section => $values) {
            foreach ($values as $k => $v) {
                if (is_float($v)) {
                    $resumen[$section][$k] = round($v, 2);
                }
            }
        }
    }
}
