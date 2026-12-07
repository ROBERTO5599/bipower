@extends('employees.layouts.main')

@section('title', 'Inventario y Piso de Venta')

@section('styles')
    <style type="text/css">
        .cursor-pointer { cursor: pointer; }
        .card-hover:hover {
            transform: translateY(-5px);
            box-shadow: 0 1rem 3rem rgba(0, 0, 0, 0.1) !important;
            transition: all 0.3s ease;
        }
        .icon-shape {
            width: 4rem;
            height: 4rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            border-radius: 50%;
        }
        .bg-light-success { background-color: rgba(25, 135, 84, 0.1); }
        .bg-light-danger { background-color: rgba(220, 53, 69, 0.1); }
        .bg-light-info { background-color: rgba(13, 202, 240, 0.1); }
        .bg-light-warning { background-color: rgba(255, 193, 7, 0.1); }
        .bg-light-primary { background-color: rgba(13, 110, 253, 0.1); }
        .bg-light-secondary { background-color: rgba(108, 117, 125, 0.1); }

        .table-responsive { overflow-x: auto; }

        /* Spinner */
        #loading-overlay {
            position: fixed;
            top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(255, 255, 255, 0.8);
            z-index: 9999;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }
        .spinner-border { width: 3rem; height: 3rem; }
        
        .metric-tooltip {
            position: relative;
            display: inline-block;
            border-bottom: 1px dotted #6c757d;
            cursor: help;
        }

        .table-piso thead th {
            background-color: #f8fafc;
            color: #475569;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            white-space: nowrap;
            padding: 0.72rem 0.85rem;
            border-bottom: 2px solid #e2e8f0;
            position: sticky;
            top: 0;
            z-index: 2;
        }

        .table-piso tbody td {
            font-size: 0.84rem;
            padding: 0.68rem 0.85rem;
            border-color: #f1f5f9;
            vertical-align: middle;
        }

        .num-cell {
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
    </style>
@endsection

@section('content')

<!-- Loading Overlay -->
<div id="loading-overlay">
    <div class="spinner-border text-primary mb-3" role="status">
        <span class="visually-hidden">Cargando...</span>
    </div>
    <h5 class="text-muted fw-bold">Analizando inventario...</h5>
</div>

<div class="container-fluid p-4" id="dashboard-content" style="display: none;">
    <div class="row mb-4">
        <div class="col-12">
            <h4 class="title fw-bold text-dark">Inventario y Piso de Venta</h4>
            <p class="text-muted">Control de valor, rotación y antigüedad del inventario en piso</p>
        </div>
    </div>

    <!-- Filtros -->
    <div class="card shadow-sm border-0 mb-4 rounded-3">
        <div class="card-body p-4">
            <form id="filter-form" class="row g-3">
                @if(auth()->check() && auth()->user()->getPbiRoleType() === 'super_admin')
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Regional</label>
                    <select name="regional_user_id" id="regional_user_id" class="form-select" onchange="const url = new URL(window.location.href); if(this.value){ url.searchParams.set('regional_user_id', this.value); } else { url.searchParams.delete('regional_user_id'); } url.searchParams.delete('sucursal_id'); window.location.href = url.toString();">
                        <option value="">-- Todos los Regionales --</option>
                        @foreach($regionales ?? [] as $reg)
                            <option value="{{ $reg->id }}" {{ (isset($regionalUserId) && $regionalUserId == $reg->id) ? 'selected' : '' }}>
                                {{ $reg->nombre_completo }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="{{ (auth()->check() && auth()->user()->getPbiRoleType() === 'super_admin') ? 'col-md-3' : 'col-md-4' }}">
                    <label class="form-label fw-semibold">Sucursal</label>
                    <select name="sucursal_id" id="sucursal_id" class="form-select">
                        <option value="">-- Todas las Sucursales --</option>
                        @foreach($sucursales ?? [] as $sucursal)
                            <option value="{{ $sucursal->id_valora_mas }}" {{ request('sucursal_id') == $sucursal->id_valora_mas ? 'selected' : '' }}>
                                {{ $sucursal->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Fecha Desde</label>
                    <input type="date" name="fecha_inicio" id="fecha_inicio" value="{{ $fechaInicio }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Fecha Hasta</label>
                    <input type="date" name="fecha_fin" id="fecha_fin" value="{{ substr($fechaFin, 0, 10) }}" class="form-control">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100 fw-bold">
                        <i class="bi bi-funnel-fill me-2"></i> Filtrar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- BALANCE DE FLUJO (PISO DE VENTA) -->
    <div class="row mb-4">
        <!-- Ingresos -->
        <div class="col-12 col-md-4 mb-3">
            <div class="card shadow-sm border-0 card-hover h-100 rounded-3 border-start border-success border-4">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h6 class="text-muted text-uppercase fw-bold ls-1 mb-0">
                            <span class="metric-tooltip" id="tooltip-ingresos" data-bs-toggle="tooltip" data-bs-html="true" title="Cargando desglose de ingresos...">
                                Ingresos
                            </span>
                        </h6>
                        <div class="icon-shape bg-light-success text-success"><i class="bi bi-arrow-down-left-circle-fill"></i></div>
                    </div>
                    <h2 class="display-6 fw-bold text-dark mb-0" id="kpi-ingresos-total">$ 0.00</h2>
                    <span class="text-muted small">Inv. Inicial + Entradas</span>
                </div>
            </div>
        </div>

        <!-- Egresos -->
        <div class="col-12 col-md-4 mb-3">
            <div class="card shadow-sm border-0 card-hover h-100 rounded-3 border-start border-danger border-4">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h6 class="text-muted text-uppercase fw-bold ls-1 mb-0">
                            <span class="metric-tooltip" id="tooltip-egresos" data-bs-toggle="tooltip" data-bs-html="true" title="Cargando desglose de egresos...">
                                Egresos
                            </span>
                        </h6>
                        <div class="icon-shape bg-light-danger text-danger"><i class="bi bi-arrow-up-right-circle-fill"></i></div>
                    </div>
                    <h2 class="display-6 fw-bold text-dark mb-0" id="kpi-egresos-total">$ 0.00</h2>
                    <span class="text-muted small">Ventas + Salidas + Apartados</span>
                </div>
            </div>
        </div>

        <!-- Total de Inventario en Piso de Ventas -->
        <div class="col-12 col-md-4 mb-3">
            <div class="card shadow-sm border-0 card-hover h-100 rounded-3 border-start border-warning border-4">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h6 class="text-muted text-uppercase fw-bold ls-1 mb-0">
                            <span class="metric-tooltip" id="tooltip-inventario" data-bs-toggle="tooltip" data-bs-html="true" title="Cargando desglose de inventario...">
                                Total de Inventario en Piso de Ventas
                            </span>
                        </h6>
                        <div class="icon-shape bg-light-warning text-warning"><i class="bi bi-box-seam-fill"></i></div>
                    </div>
                    <h2 class="display-6 fw-bold text-dark mb-0" id="kpi-total-inventario-piso">$ 0.00</h2>
                    <span class="text-muted small">Inventario al corte del periodo</span>
                </div>
            </div>
        </div>
    </div>

    <!-- KPIS SECUNDARIOS -->
    <div class="row mb-4">
        <!-- Artículos en Piso -->
        <div class="col-12 col-md-4 mb-3">
            <div class="card shadow-sm border-0 card-hover h-100 rounded-3">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h6 class="text-muted text-uppercase fw-bold ls-1 mb-0" style="font-size: 0.8rem;">
                            <span class="metric-tooltip" id="tooltip-articulos" data-bs-toggle="tooltip" data-bs-html="true" title="Artículos disponibles en piso">
                                Artículos en Piso <i class="bi bi-info-circle ms-1 text-info small"></i>
                            </span>
                        </h6>
                        <div class="icon-shape bg-light-info text-info">
                            <i class="bi bi-upc-scan"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-dark mb-0" id="kpi-total-articulos">0</h3>
                    <span class="text-muted small">Oro: <span class="fw-bold text-warning" id="kpi-count-oro">0</span> | Varios: <span class="fw-bold text-info" id="kpi-count-varios">0</span> | Autos: <span class="fw-bold text-primary" id="kpi-count-autos">0</span></span>
                </div>
            </div>
        </div>

        <!-- Antigüedad en Piso -->
        <div class="col-12 col-md-4 mb-3">
            <div class="card shadow-sm border-0 card-hover h-100 rounded-3">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h6 class="text-muted text-uppercase fw-bold ls-1 mb-0" style="font-size: 0.8rem;">
                            <span class="metric-tooltip" id="tooltip-antiguedad" data-bs-toggle="tooltip" data-bs-html="true" title="Cargando detalle de antigüedad...">
                                Antigüedad en Piso <i class="bi bi-info-circle ms-1 text-warning small"></i>
                            </span>
                        </h6>
                        <div class="icon-shape bg-light-warning text-warning">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-dark mb-0" id="kpi-antiguedad-promedio">0 días</h3>
                    <span class="text-muted small">
                        >30d: <span class="fw-bold text-dark" id="kpi-porcentaje-30">0%</span> | 
                        >60d: <span class="fw-bold text-dark" id="kpi-porcentaje-60">0%</span> | 
                        >90d: <span class="fw-bold text-dark" id="kpi-porcentaje-90">0%</span> | 
                        >150d: <span class="fw-bold text-danger" id="kpi-porcentaje-150">0%</span>
                    </span>
                </div>
            </div>
        </div>

        <!-- Pérdidas y Merma -->
        <div class="col-12 col-md-4 mb-3">
            <div class="card shadow-sm border-0 card-hover h-100 rounded-3">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h6 class="text-muted text-uppercase fw-bold ls-1 mb-0" style="font-size: 0.8rem;">Pérdidas y Merma</h6>
                        <div class="icon-shape bg-light-danger text-danger">
                            <i class="bi bi-shield-x"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-dark mb-0" id="kpi-perdidas">$ 0.00</h3>
                    <span class="text-muted small">Artículos dados de baja o siniestrados</span>
                </div>
            </div>
        </div>
    </div>

    <!-- DISTRIBUCIÓN EN PISO DE VENTA POR CATEGORÍA -->
    <div class="row mb-4 g-4">
        <!-- Gráfica Top Categorías -->
        <div class="col-12 col-lg-5">
            <div class="card shadow-sm border-0 h-100 rounded-3">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div>
                        <h5 class="fw-bold text-dark mb-0">
                            <i class="bi bi-pie-chart-fill text-primary me-1"></i> Distribución en Piso por Categoría
                        </h5>
                        <small class="text-muted">Top 10 categorías con mayor peso en piso de venta</small>
                    </div>
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-primary active btn-cat-metric" data-metric="valor">Valor ($)</button>
                        <button type="button" class="btn btn-outline-primary btn-cat-metric" data-metric="piezas">Piezas</button>
                    </div>
                </div>
                <div class="card-body p-4">
                    <div style="height: 370px; position: relative;">
                        <canvas id="distribucionCategoriaChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabla Desglose por Categoría -->
        <div class="col-12 col-lg-7">
            <div class="card shadow-sm border-0 h-100 rounded-3">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <div>
                            <h5 class="fw-bold text-dark mb-0">Detalle de Categorías en Piso de Venta</h5>
                            <small class="text-muted">Piezas, valor de inventario, participación y antigüedad por categoría</small>
                        </div>
                        <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2" id="badge-total-categorias">0 categorías</span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-outline-secondary active btn-cat-fam" data-fam="todas">Todas</button>
                            <button type="button" class="btn btn-outline-warning btn-cat-fam" data-fam="Alhajas">Alhajas</button>
                            <button type="button" class="btn btn-outline-info btn-cat-fam" data-fam="Varios">Varios</button>
                            <button type="button" class="btn btn-outline-primary btn-cat-fam" data-fam="Autos">Autos</button>
                        </div>
                        <div class="input-group input-group-sm" style="max-width: 230px;">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" class="form-control" id="buscador-categorias-piso" placeholder="Buscar categoría...">
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 390px; overflow-y: auto;">
                        <table class="table table-hover table-piso mb-0">
                            <thead>
                                <tr>
                                    <th class="text-center" style="width: 45px;">#</th>
                                    <th>Categoría</th>
                                    <th class="text-end">Piezas</th>
                                    <th class="text-end">Valor en Piso</th>
                                    <th style="width: 120px;">% Valor</th>
                                    <th class="text-end">Ticket Prom.</th>
                                    <th class="text-center">Antig. Prom.</th>
                                </tr>
                            </thead>
                            <tbody id="tabla-distribucion-categorias">
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">Cargando categorías...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Gráficos -->
    <div class="row mb-4">
        <!-- Distribución de Antigüedad -->
        <div class="col-md-6 mb-3">
            <div class="card shadow-sm border-0 h-100 rounded-3">
                <div class="card-header bg-white border-0 pt-4 px-4">
                    <h5 class="fw-bold mb-0">Distribución por Antigüedad</h5>
                </div>
                <div class="card-body p-4">
                    <canvas id="distribucionAntiguedadChart" height="250"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Valor por Sucursal -->
        <div class="col-md-6 mb-3">
            <div class="card shadow-sm border-0 h-100 rounded-3">
                <div class="card-header bg-white border-0 pt-4 px-4 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0">Inventario y Antigüedad por Sucursal</h5>
                </div>
                <div class="card-body p-4">
                    <canvas id="valorSucursalChart" height="250"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabla Top Artículos Añejos -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm border-0 rounded-3">
                <div class="card-header bg-white border-0 pt-4 px-4">
                    <h5 class="fw-bold mb-0">Ranking: Artículos más añejos en piso</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th class="ps-4 py-3 text-uppercase text-muted small fw-bold">Artículo</th>
                                    <th class="py-3 text-uppercase text-muted small fw-bold">Familia</th>
                                    <th class="py-3 text-uppercase text-muted small fw-bold">Sucursal</th>
                                    <th class="py-3 text-uppercase text-muted small fw-bold text-end">Valor Inv.</th>
                                    <th class="pe-4 py-3 text-uppercase text-muted small fw-bold text-center">Días en Piso</th>
                                </tr>
                            </thead>
                            <tbody id="top-articulos-body">
                                <tr><td colspan="5" class="text-center text-muted py-3">Cargando datos...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Marcas -->
<div class="modal fade" id="modalMarcas" tabindex="-1" aria-labelledby="modalMarcasLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-3">
            <div class="modal-header bg-primary text-white border-0 py-3">
                <h5 class="modal-title fw-bold" id="modalMarcasLabel">
                    <i class="bi bi-tag-fill me-2"></i> Top 10 Marcas
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3 text-muted" id="modal-subtitle" style="font-size: 0.9rem;">
                    Mostrando las marcas más comunes en el piso de venta para este artículo.
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-uppercase text-muted small fw-bold">Marca</th>
                                <th class="text-uppercase text-muted small fw-bold text-center">Unidades</th>
                                <th class="text-uppercase text-muted small fw-bold text-end">Valor Inventario</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-marcas-top">
                            <!-- Filas dinámicas -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        'use strict';

        let distribucionAntiguedadChart = null;
        let valorSucursalChart = null;
        let distribucionCategoriaChart = null;
        let currentCatMetric = 'valor';
        let currentCatFamily = 'todas';
        let cachedCategorias = [];
        let cachedChartCategorias = null;

        const formatter = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
        const numberFormatter = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: 0 });

        const overlay = document.getElementById('loading-overlay');
        const dashboard = document.getElementById('dashboard-content');
        const form = document.getElementById('filter-form');

        loadData();

        form.addEventListener('submit', function(e) {
            e.preventDefault();
            loadData();
        });

        function loadData() {
            overlay.style.display = 'flex';
            dashboard.style.opacity = '0.5';

            const formData = new FormData(form);
            const urlParams = new URLSearchParams(formData).toString();

            fetch(`{{ route('inventario-piso.data') }}?${urlParams}`)
                .then(response => {
                    if (!response.ok) throw new Error('Network error');
                    return response.json();
                })
                .then(data => {
                    updateDashboard(data);
                })
                .catch(error => {
                    console.error("Error:", error);
                })
                .finally(() => {
                    overlay.style.display = 'none';
                    dashboard.style.display = 'block';
                    dashboard.style.opacity = '1';
                });
        }

        function updateElementText(id, text) {
            const el = document.getElementById(id);
            if (el) el.innerText = text;
        }

        function updateElementHTML(id, html) {
            const el = document.getElementById(id);
            if (el) el.innerHTML = html;
        }

        function updateDashboard(data) {
            // KPIs Principales - Flujo Financiero
            updateElementText('kpi-ingresos-total', formatter.format(data.ingresosTotales || 0));
            updateElementText('kpi-egresos-total', formatter.format(data.egresosTotales || 0));
            updateElementText('kpi-total-inventario-piso', formatter.format(data.inventarioPisoNeto || 0));
            
            // KPIs Secundarios
            updateElementText('kpi-total-articulos', numberFormatter.format(data.totalArticulosN || 0));
            updateElementText('kpi-count-oro', numberFormatter.format(data.countOro || 0));
            updateElementText('kpi-count-varios', numberFormatter.format(data.countVarios || 0));
            updateElementText('kpi-count-autos', numberFormatter.format(data.countAutos || 0));
            
            updateElementText('kpi-antiguedad-promedio', `${numberFormatter.format(data.antiguedadPromedioDias || 0)} días`);
            updateElementText('kpi-porcentaje-30', `${(data.porcentajeMas30 || 0).toFixed(1)}%`);
            updateElementText('kpi-porcentaje-60', `${(data.porcentajeMas60 || 0).toFixed(1)}%`);
            updateElementText('kpi-porcentaje-90', `${(data.porcentajeMas90 || 0).toFixed(1)}%`);
            updateElementText('kpi-porcentaje-150', `${(data.porcentajeMas150 || 0).toFixed(1)}%`);

            updateElementText('kpi-perdidas', formatter.format(data.perdidasMerma || 0));

            // Tooltip Antigüedad
            const tooltipAntiguedadEl = document.getElementById('tooltip-antiguedad');
            if (tooltipAntiguedadEl && typeof bootstrap !== 'undefined') {
                let tooltipHtmlAntiguedad = `
                    <div class="custom-tooltip text-start" style="font-size:0.83rem; line-height: 1.5; min-width: 270px;">
                        <div class="fw-bold mb-1 border-bottom pb-1 text-warning"><i class="bi bi-hourglass-split me-1"></i>Antigüedad en Piso de Ventas</div>
                        <div class="mb-2">Promedio de días que llevan los artículos en mostrador o piso de venta sin venderse.</div>
                        <div class="d-flex justify-content-between"><span>Con más de 1 mes (>30d):</span> <span class="fw-bold">${(data.porcentajeMas30 || 0).toFixed(1)}%</span></div>
                        <div class="d-flex justify-content-between"><span>Con más de 2 meses (>60d):</span> <span class="fw-bold">${(data.porcentajeMas60 || 0).toFixed(1)}%</span></div>
                        <div class="d-flex justify-content-between"><span>Con más de 3 meses (>90d):</span> <span class="fw-bold">${(data.porcentajeMas90 || 0).toFixed(1)}%</span></div>
                        <div class="d-flex justify-content-between"><span>Con más de 5 meses (>150d):</span> <span class="fw-bold text-danger">${(data.porcentajeMas150 || 0).toFixed(1)}%</span></div>
                        <div class="d-flex justify-content-between border-top pt-1 fw-bold"><span>Promedio general:</span> <span class="text-warning">${numberFormatter.format(data.antiguedadPromedioDias || 0)} días</span></div>
                    </div>
                `;
                const existingTooltipAntiguedad = bootstrap.Tooltip.getInstance(tooltipAntiguedadEl);
                if (existingTooltipAntiguedad) existingTooltipAntiguedad.dispose();
                tooltipAntiguedadEl.setAttribute('data-bs-original-title', tooltipHtmlAntiguedad);
                tooltipAntiguedadEl.setAttribute('title', tooltipHtmlAntiguedad);
                new bootstrap.Tooltip(tooltipAntiguedadEl, { html: true, placement: 'top' });
            }

            // Tooltip Ingresos
            const tooltipIngresosEl = document.getElementById('tooltip-ingresos');
            if (tooltipIngresosEl && typeof bootstrap !== 'undefined') {
                let tooltipHtml = `
                    <div class="custom-tooltip text-start" style="font-size:0.8rem; line-height: 1.5; min-width: 260px;">
                        <strong class="d-block mb-1 border-bottom pb-1">Desglose de Ingresos (Entradas):</strong>
                        <div class="d-flex justify-content-between"><span>Inventario Inicial:</span> <span class="fw-bold text-success">${formatter.format(data.inventarioInicial || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Dotaciones (+):</span> <span class="fw-bold">${formatter.format(data.dotaciones || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Pase a Almoneda (+):</span> <span class="fw-bold">${formatter.format(data.depositaria || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Devolución Crédito (+):</span> <span class="fw-bold">${formatter.format(data.devolucion || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Remate Apartados (+):</span> <span class="fw-bold">${formatter.format(data.remate || 0)}</span></div>
                        <hr class="my-1">
                        <div class="d-flex justify-content-between fw-bold"><span>INGRESOS TOTALES</span> <span class="text-success">${formatter.format(data.ingresosTotales || 0)}</span></div>
                    </div>
                `;
                const existingTooltip = bootstrap.Tooltip.getInstance(tooltipIngresosEl);
                if (existingTooltip) existingTooltip.dispose();
                tooltipIngresosEl.setAttribute('data-bs-original-title', tooltipHtml);
                tooltipIngresosEl.setAttribute('title', tooltipHtml);
                new bootstrap.Tooltip(tooltipIngresosEl, { html: true, placement: 'top' });
            }

            // Tooltip Egresos
            const tooltipEgresosEl = document.getElementById('tooltip-egresos');
            if (tooltipEgresosEl && typeof bootstrap !== 'undefined') {
                let tooltipHtmlEgresos = `
                    <div class="custom-tooltip text-start" style="font-size:0.8rem; line-height: 1.5; min-width: 260px;">
                        <strong class="d-block mb-1 border-bottom pb-1">Desglose de Egresos (Salidas):</strong>
                        <div class="d-flex justify-content-between"><span>Ventas (-):</span> <span class="fw-bold text-danger">${formatter.format(data.ventas || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Apartados (-):</span> <span class="fw-bold">${formatter.format(data.apartado || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Salidas (Bajas) (-):</span> <span class="fw-bold">${formatter.format(data.salidas || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Traspasos (-):</span> <span class="fw-bold">${formatter.format(data.traspaso || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Refrendo Ext. (-):</span> <span class="fw-bold">${formatter.format(data.refrendoExtemporaneo || 0)}</span></div>
                        <hr class="my-1">
                        <div class="d-flex justify-content-between fw-bold"><span>EGRESOS TOTALES</span> <span class="text-danger">${formatter.format(data.egresosTotales || 0)}</span></div>
                    </div>
                `;
                const existingTooltipEgresos = bootstrap.Tooltip.getInstance(tooltipEgresosEl);
                if (existingTooltipEgresos) existingTooltipEgresos.dispose();
                tooltipEgresosEl.setAttribute('data-bs-original-title', tooltipHtmlEgresos);
                tooltipEgresosEl.setAttribute('title', tooltipHtmlEgresos);
                new bootstrap.Tooltip(tooltipEgresosEl, { html: true, placement: 'top' });
            }

            // Tooltip Piso de Ventas al corte
            const tooltipInventarioEl = document.getElementById('tooltip-inventario');
            if (tooltipInventarioEl && typeof bootstrap !== 'undefined') {
                let tooltipHtmlInventario = `
                    <div class="custom-tooltip text-start" style="font-size:0.8rem; line-height: 1.5; min-width: 280px;">
                        <strong class="d-block mb-1 border-bottom pb-1 text-warning"><i class="bi bi-box-seam me-1"></i>Inventario en Piso de Venta:</strong>
                        <div class="d-flex justify-content-between"><span>Oro:</span> <span class="fw-bold text-warning">${formatter.format(data.valorOro || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Varios / Mercancía:</span> <span class="fw-bold text-info">${formatter.format(data.valorVarios || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Autos:</span> <span class="fw-bold text-primary">${formatter.format(data.valorAutos || 0)}</span></div>
                        <hr class="my-1">
                        <div class="d-flex justify-content-between fw-bold"><span>TOTAL AL CORTE</span> <span class="text-success">${formatter.format(data.valorTotalInventario || 0)}</span></div>
                    </div>
                `;
                const existingTooltipInventario = bootstrap.Tooltip.getInstance(tooltipInventarioEl);
                if (existingTooltipInventario) existingTooltipInventario.dispose();
                tooltipInventarioEl.setAttribute('data-bs-original-title', tooltipHtmlInventario);
                tooltipInventarioEl.setAttribute('title', tooltipHtmlInventario);
                new bootstrap.Tooltip(tooltipInventarioEl, { html: true, placement: 'top' });
            }

            // Tooltip Artículos en Piso
            const tooltipArticulosEl = document.getElementById('tooltip-articulos');
            if (tooltipArticulosEl && typeof bootstrap !== 'undefined') {
                let tooltipHtmlArticulos = `
                    <div class="custom-tooltip text-start" style="font-size:0.8rem; line-height: 1.5; min-width: 260px;">
                        <strong class="d-block mb-1 border-bottom pb-1 text-info"><i class="bi bi-upc-scan me-1"></i>Prendas en Piso de Venta:</strong>
                        <div class="d-flex justify-content-between"><span>Oro:</span> <span class="fw-bold text-warning">${numberFormatter.format(data.countOro || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Varios / Mercancía:</span> <span class="fw-bold text-info">${numberFormatter.format(data.countVarios || 0)}</span></div>
                        <div class="d-flex justify-content-between"><span>Autos:</span> <span class="fw-bold text-primary">${numberFormatter.format(data.countAutos || 0)}</span></div>
                        <hr class="my-1">
                        <div class="d-flex justify-content-between fw-bold"><span>TOTAL PRENDAS</span> <span class="text-primary">${numberFormatter.format(data.totalArticulosN || 0)}</span></div>
                    </div>
                `;
                const existingTooltipArticulos = bootstrap.Tooltip.getInstance(tooltipArticulosEl);
                if (existingTooltipArticulos) existingTooltipArticulos.dispose();
                tooltipArticulosEl.setAttribute('data-bs-original-title', tooltipHtmlArticulos);
                tooltipArticulosEl.setAttribute('title', tooltipHtmlArticulos);
                new bootstrap.Tooltip(tooltipArticulosEl, { html: true, placement: 'top' });
            }

            // Tablas
            const tbody = document.getElementById('top-articulos-body');
            tbody.innerHTML = '';
            if (data.topArticulosAnejos && data.topArticulosAnejos.length > 0) {
                data.topArticulosAnejos.forEach(item => {
                    const tr = document.createElement('tr');
                    const codPrenda = item.cod_prenda;
                    let badgeClass = item.dias > 150 ? 'bg-dark text-white' : (item.dias > 90 ? 'bg-danger' : (item.dias > 60 ? 'bg-warning text-dark' : 'bg-secondary'));
                    
                    if (codPrenda) {
                        tr.className = 'cursor-pointer';
                        tr.title = 'Haz clic para ver marcas';
                        tr.innerHTML = `
                            <td class="ps-4 py-3 fw-bold text-dark">
                                <i class="bi bi-info-circle text-primary me-1"></i> ${escapeHtml(item.articulo || item.id)}
                            </td>
                            <td class="py-3 text-muted">${escapeHtml(item.familia)}</td>
                            <td class="py-3">${escapeHtml(item.sucursal)}</td>
                            <td class="py-3 text-end fw-bold text-success">${formatter.format(item.valor)}</td>
                            <td class="pe-4 py-3 text-center">
                                <span class="badge ${badgeClass} rounded-pill px-3 py-2">${item.dias} días</span>
                            </td>
                        `;
                        tr.addEventListener('click', function() {
                            mostrarMarcas(codPrenda, item.articulo || item.id);
                        });
                    } else {
                        tr.innerHTML = `
                            <td class="ps-4 py-3 fw-bold text-dark">${escapeHtml(item.articulo || item.id)}</td>
                            <td class="py-3 text-muted">${escapeHtml(item.familia)}</td>
                            <td class="py-3">${escapeHtml(item.sucursal)}</td>
                            <td class="py-3 text-end fw-bold text-success">${formatter.format(item.valor)}</td>
                            <td class="pe-4 py-3 text-center">
                                <span class="badge ${badgeClass} rounded-pill px-3 py-2">${item.dias} días</span>
                            </td>
                        `;
                    }
                    tbody.appendChild(tr);
                });
            } else {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">Aún no hay datos para mostrar</td></tr>';
            }

            // Distribución por Categoría
            cachedCategorias = data.distribucionCategorias || [];
            cachedChartCategorias = data.chartDistribucionCategoria || null;
            renderDistribucionCategoriaChart();
            renderTablaCategorias();

            // Gráficos
            updateStackedBarChart(data.chartDistribucionAntiguedad);
            updateMixedChart(data.chartValorAntiguedadSucursal);
        }

        function renderDistribucionCategoriaChart() {
            const ctx = document.getElementById('distribucionCategoriaChart');
            if (!ctx) return;

            if (distribucionCategoriaChart) distribucionCategoriaChart.destroy();
            if (!cachedChartCategorias || !cachedChartCategorias.labels || cachedChartCategorias.labels.length === 0) return;

            const isValor = currentCatMetric === 'valor';
            const values = isValor ? cachedChartCategorias.valores : cachedChartCategorias.piezas;
            const totalSum = values.reduce((acc, v) => acc + Number(v || 0), 0);

            const palette = [
                '#f59e0b', '#3b82f6', '#10b981', '#6366f1', '#06b6d4',
                '#ec4899', '#8b5cf6', '#ef4444', '#14b8a6', '#f97316', '#94a3b8'
            ];

            distribucionCategoriaChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: cachedChartCategorias.labels,
                    datasets: [{
                        label: isValor ? 'Valor en Piso ($)' : 'Piezas en Piso',
                        data: values,
                        backgroundColor: cachedChartCategorias.labels.map((_, idx) => palette[idx % palette.length]),
                        borderRadius: 6,
                        maxBarThickness: 24
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    const i = context.dataIndex;
                                    const val = cachedChartCategorias.valores[i] || 0;
                                    const pzs = cachedChartCategorias.piezas[i] || 0;
                                    const cur = isValor ? val : pzs;
                                    const pct = totalSum > 0 ? ((cur / totalSum) * 100).toFixed(1) : '0.0';
                                    return isValor
                                        ? ` ${formatter.format(val)} (${pct}%) • ${numberFormatter.format(pzs)} pzas`
                                        : ` ${numberFormatter.format(pzs)} piezas (${pct}%) • ${formatter.format(val)}`;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            ticks: {
                                callback: value => isValor ? formatter.format(value) : numberFormatter.format(value)
                            }
                        },
                        y: {
                            grid: { display: false },
                            ticks: { font: { size: 11, weight: '600' } }
                        }
                    }
                }
            });
        }

        function renderTablaCategorias() {
            const tbody = document.getElementById('tabla-distribucion-categorias');
            const badgeEl = document.getElementById('badge-total-categorias');
            if (!tbody) return;

            const q = (document.getElementById('buscador-categorias-piso')?.value || '').toLowerCase().trim();

            const filtradas = cachedCategorias.filter(item => {
                if (currentCatFamily !== 'todas' && item.familia !== currentCatFamily) {
                    return false;
                }
                if (q && !item.categoria.toLowerCase().includes(q) && !item.familia.toLowerCase().includes(q)) {
                    return false;
                }
                return true;
            });

            if (badgeEl) {
                badgeEl.textContent = `${numberFormatter.format(filtradas.length)} ${filtradas.length === 1 ? 'categoría' : 'categorías'}`;
            }

            if (filtradas.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No se encontraron categorías con el filtro seleccionado.</td></tr>';
                return;
            }

            const famBadgeMap = {
                'Alhajas': 'bg-warning text-dark',
                'Varios': 'bg-info bg-opacity-25 text-dark',
                'Autos': 'bg-primary bg-opacity-25 text-primary'
            };

            let html = '';
            filtradas.forEach((cat, idx) => {
                const famBadge = famBadgeMap[cat.familia] || 'bg-light text-dark border';
                const pctVal = Math.min(100, Math.max(0, Number(cat.porcentaje_valor || 0)));
                const antig = Number(cat.antiguedad_promedio || 0);
                const antigBadge = antig > 150
                    ? 'bg-danger text-white'
                    : (antig > 90 ? 'bg-warning text-dark' : 'bg-success bg-opacity-15 text-success');

                html += `
                    <tr>
                        <td class="text-center text-muted fw-semibold num-cell">${idx + 1}</td>
                        <td>
                            <div class="fw-bold text-dark">${escapeHtml(cat.categoria)}</div>
                            <span class="badge ${famBadge}" style="font-size: 0.68rem;">${escapeHtml(cat.familia)}</span>
                        </td>
                        <td class="text-end num-cell">
                            <div class="fw-bold text-dark">${numberFormatter.format(cat.piezas)}</div>
                            <small class="text-muted">${Number(cat.porcentaje_piezas || 0).toFixed(1)}%</small>
                        </td>
                        <td class="text-end fw-bold text-success num-cell">${formatter.format(cat.valor)}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="progress flex-grow-1" style="height: 6px;">
                                    <div class="progress-bar bg-primary" style="width: ${pctVal}%"></div>
                                </div>
                                <span class="small fw-semibold text-secondary num-cell" style="min-width: 38px;">${pctVal.toFixed(1)}%</span>
                            </div>
                        </td>
                        <td class="text-end text-muted num-cell">${formatter.format(cat.ticket_promedio)}</td>
                        <td class="text-center num-cell">
                            <span class="badge ${antigBadge} rounded-pill px-2 py-1">${antig.toFixed(0)} d</span>
                        </td>
                    </tr>
                `;
            });

            tbody.innerHTML = html;
        }

        // Eventos controles de Distribución por Categoría
        document.querySelectorAll('.btn-cat-metric').forEach(btn => {
            btn.addEventListener('click', function () {
                document.querySelectorAll('.btn-cat-metric').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                currentCatMetric = this.getAttribute('data-metric');
                renderDistribucionCategoriaChart();
            });
        });

        document.querySelectorAll('.btn-cat-fam').forEach(btn => {
            btn.addEventListener('click', function () {
                document.querySelectorAll('.btn-cat-fam').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                currentCatFamily = this.getAttribute('data-fam');
                renderTablaCategorias();
            });
        });

        const buscadorCatPiso = document.getElementById('buscador-categorias-piso');
        if (buscadorCatPiso) {
            buscadorCatPiso.addEventListener('input', renderTablaCategorias);
        }

        function updateStackedBarChart(chartData) {
            const ctx = document.getElementById('distribucionAntiguedadChart');
            if (!ctx) return;
            
            if (distribucionAntiguedadChart) distribucionAntiguedadChart.destroy();
            if (!chartData) return;

            distribucionAntiguedadChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: chartData.labels,
                    datasets: [
                        {
                            label: 'Oro',
                            data: chartData.data_oro,
                            backgroundColor: '#ffc107',
                        },
                        {
                            label: 'Varios',
                            data: chartData.data_varios,
                            backgroundColor: '#0dcaf0',
                        },
                        {
                            label: 'Autos',
                            data: chartData.data_autos || [],
                            backgroundColor: '#0d6efd',
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' }
                    },
                    scales: {
                        x: { stacked: true },
                        y: { stacked: true, beginAtZero: true }
                    }
                }
            });
        }

        function updateMixedChart(chartData) {
            const ctx = document.getElementById('valorSucursalChart');
            if (!ctx) return;
            
            if (valorSucursalChart) valorSucursalChart.destroy();
            if (!chartData) return;

            valorSucursalChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: chartData.labels,
                    datasets: [
                        {
                            type: 'line',
                            label: 'Antigüedad Prom. (días)',
                            data: chartData.antiguedad,
                            borderColor: '#dc3545',
                            backgroundColor: '#dc3545',
                            yAxisID: 'y1',
                            tension: 0.1
                        },
                        {
                            type: 'bar',
                            label: 'Valor de Inventario',
                            data: chartData.valores,
                            backgroundColor: '#0d6efd',
                            borderRadius: 4,
                            yAxisID: 'y'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false,
                    },
                    scales: {
                        y: {
                            type: 'linear',
                            display: true,
                            position: 'left',
                            ticks: { callback: value => formatter.format(value) }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            grid: { drawOnChartArea: false },
                            ticks: { callback: value => value + ' d' }
                        }
                    }
                }
            });
        }

        function escapeHtml(str) {
            if (!str) return '';
            return str.replace(/&/g, '&amp;')
                      .replace(/</g, '&lt;')
                      .replace(/>/g, '&gt;')
                      .replace(/"/g, '&quot;')
                      .replace(/'/g, '&#039;');
        }

        function mostrarMarcas(codPrenda, prendaNombre) {
            if (!codPrenda) return;
            const modalElement = document.getElementById('modalMarcas');
            const tbodyMarcas = document.getElementById('tbody-marcas-top');
            const subtitle = document.getElementById('modal-subtitle');
            const label = document.getElementById('modalMarcasLabel');
            
            if (!modalElement || !tbodyMarcas) return;

            label.innerHTML = `<i class="bi bi-tag-fill me-2"></i> Top 10 Marcas: ${escapeHtml(prendaNombre)}`;
            subtitle.innerText = `Mostrando las marcas más comunes en el piso de venta para este artículo.`;
            tbodyMarcas.innerHTML = '<tr><td colspan="3" class="text-center py-4"><div class="spinner-border spinner-border-sm text-primary" role="status"></div> Cargando...</td></tr>';
            
            // Mostrar modal
            const modal = new bootstrap.Modal(modalElement);
            modal.show();

            const sucursalId = document.getElementById('sucursal_id').value;

            const params = new URLSearchParams({
                cod_prenda: codPrenda,
                sucursal_id: sucursalId
            }).toString();

            fetch(`{{ route('inventario-piso.top-marcas') }}?${params}`)
                .then(r => r.json())
                .then(data => {
                    tbodyMarcas.innerHTML = '';
                    if (!data || data.length === 0) {
                        tbodyMarcas.innerHTML = `<tr><td colspan="3" class="text-center text-muted py-4">No se encontraron marcas registradas para este artículo.</td></tr>`;
                        return;
                    }
                    data.forEach((item, index) => {
                        const tr = document.createElement('tr');
                        let badgeClass = 'bg-secondary';
                        if (index === 0) badgeClass = 'bg-warning text-dark';
                        else if (index === 1) badgeClass = 'bg-light text-dark border';
                        else if (index === 2) badgeClass = 'bg-danger text-white';
                        
                        tr.innerHTML = `
                            <td>
                                <span class="badge ${badgeClass} rounded-pill me-2" style="width: 24px; display: inline-block; text-align: center;">${index + 1}</span>
                                <span class="fw-semibold text-dark">${escapeHtml(item.marca || 'Desconocido')}</span>
                            </td>
                            <td class="text-center fw-bold">${numberFormatter.format(item.total)}</td>
                            <td class="text-end text-primary fw-bold">${formatter.format(item.monto)}</td>
                        `;
                        tbodyMarcas.appendChild(tr);
                    });
                })
                .catch(err => {
                    console.error("Error cargando marcas:", err);
                    tbodyMarcas.innerHTML = `<tr><td colspan="3" class="text-center text-danger py-4">Error al cargar marcas</td></tr>`;
                });
        }
    });
</script>
@endsection
