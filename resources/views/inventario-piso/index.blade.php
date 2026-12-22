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

        .row-fecha-active {
            background-color: rgba(13, 110, 253, 0.08) !important;
        }

        .obs-truncate {
            max-width: 210px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            display: block;
        }

        .hover-bg:hover {
            background-color: #f1f5f9;
        }

        .sucursal-check-item {
            transition: background-color 0.15s ease;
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
    <div class="row mb-4 align-items-center">
        <div class="col-12 col-md-8">
            <h4 class="title fw-bold text-dark mb-1">Inventario y Piso de Venta</h4>
            <p class="text-muted mb-0">Control de valor, rotación y antigüedad del inventario en piso</p>
        </div>
        <div class="col-12 col-md-4 text-md-end mt-2 mt-md-0">
            <a href="#seccion-autovaluados" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-semibold shadow-sm">
                <i class="bi bi-stars me-1"></i> Mercancía Autovaluada
                <span class="badge bg-primary text-white ms-1 rounded-pill" id="badge-shortcut-auto-piso">0 en piso</span>
            </a>
        </div>
    </div>

    <!-- Filtros -->
    <div class="card shadow-sm border-0 mb-4 rounded-3">
        <div class="card-body p-4">
            <form id="filter-form" class="row g-3">
                @if(auth()->check() && auth()->user()->getPbiRoleType() === 'super_admin')
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Regional</label>
                    <select name="regional_user_id" id="regional_user_id" class="form-select" onchange="const url = new URL(window.location.href); if(this.value){ url.searchParams.set('regional_user_id', this.value); } else { url.searchParams.delete('regional_user_id'); } url.searchParams.delete('sucursal_id'); window.location.href = url.toString();">
                        <option value="">-- Todos --</option>
                        @foreach($regionales ?? [] as $reg)
                            <option value="{{ $reg->id }}" {{ (isset($regionalUserId) && $regionalUserId == $reg->id) ? 'selected' : '' }}>
                                {{ $reg->nombre_completo }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="{{ (auth()->check() && auth()->user()->getPbiRoleType() === 'super_admin') ? 'col-md-3' : 'col-md-3' }}">
                    @php
                        $selectedSucIds = array_values(array_filter(array_map('trim', explode(',', (string) request('sucursal_id', '')))));
                        $isAllSucInit = empty($selectedSucIds) || in_array('all', $selectedSucIds, true);
                    @endphp
                    <div class="dropdown position-relative" id="dropdown-sucursal-container">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-semibold mb-0"><i class="bi bi-shop me-1 text-primary"></i>Sucursales</label>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle py-0 px-2 fw-semibold" id="badge-sucursales-count" style="font-size: 0.72rem;">Todas</span>
                        </div>
                        <input type="hidden" name="sucursal_id" id="sucursal_id" value="{{ $isAllSucInit ? '' : implode(',', $selectedSucIds) }}">
                        <button class="btn btn-outline-secondary form-select fw-semibold text-start d-flex justify-content-between align-items-center bg-white shadow-none"
                                type="button"
                                id="dropdownSucursalesBtn"
                                aria-expanded="false"
                                style="border-color: #dee2e6; color: #212529;">
                            <span class="text-truncate me-2" id="dropdownSucursalesLabel">-- Todas las Sucursales --</span>
                        </button>
                        <div class="dropdown-menu shadow-lg p-2 rounded-3 border" id="dropdownSucursalesMenu" aria-labelledby="dropdownSucursalesBtn" style="min-width: 280px; max-width: 330px; z-index: 1080; top: 100%; left: 0;">
                            <!-- Búsqueda y acciones rápidas -->
                            <div class="px-1 pb-2 border-bottom mb-2">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                                    <input type="text" class="form-control bg-light border-start-0" id="search-sucursales-input" placeholder="Buscar sucursal...">
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-2 px-1">
                                    <button type="button" class="btn btn-link p-0 text-primary text-decoration-none small fw-semibold" id="btn-select-all-sucursales">
                                        <i class="bi bi-check-all me-1"></i>Todas
                                    </button>
                                    <button type="button" class="btn btn-link p-0 text-muted text-decoration-none small fw-semibold" id="btn-clear-sucursales">
                                        <i class="bi bi-x-circle me-1"></i>Limpiar
                                    </button>
                                </div>
                            </div>
                            <!-- Lista de sucursales con checkboxes -->
                            <div class="overflow-auto" id="sucursales-checkboxes-list" style="max-height: 240px;">
                                @if(count($sucursales ?? []) > 1)
                                <div class="form-check py-1 px-3 rounded hover-bg sucursal-check-item">
                                    <input class="form-check-input cursor-pointer" type="checkbox" value="all" id="check-suc-all" {{ $isAllSucInit ? 'checked' : '' }}>
                                    <label class="form-check-label fw-bold cursor-pointer text-primary w-100" for="check-suc-all">
                                        -- Todas las Sucursales --
                                    </label>
                                </div>
                                @endif
                                @foreach($sucursales ?? [] as $sucursal)
                                    <div class="form-check py-1 px-3 rounded hover-bg sucursal-check-item" data-nombre="{{ strtolower($sucursal->nombre) }}">
                                        <input class="form-check-input check-sucursal cursor-pointer"
                                               type="checkbox"
                                               value="{{ $sucursal->id_valora_mas }}"
                                               id="check-suc-{{ $sucursal->id_valora_mas }}"
                                               data-nombre="{{ $sucursal->nombre }}"
                                               {{ (!$isAllSucInit && in_array((string) $sucursal->id_valora_mas, $selectedSucIds, true)) ? 'checked' : '' }}>
                                        <label class="form-check-label cursor-pointer text-dark w-100" for="check-suc-{{ $sucursal->id_valora_mas }}">
                                            {{ $sucursal->nombre }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Fecha Desde</label>
                    <input type="date" name="fecha_inicio" id="fecha_inicio" value="{{ $fechaInicio }}" class="form-control">
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Fecha Hasta</label>
                    <input type="date" name="fecha_fin" id="fecha_fin" value="{{ substr($fechaFin, 0, 10) }}" class="form-control">
                </div>
                <div class="{{ (auth()->check() && auth()->user()->getPbiRoleType() === 'super_admin') ? 'col-md-2' : 'col-md-3' }}">
                    <label class="form-label fw-semibold">Autovaluado</label>
                    <select name="autovaluado" id="autovaluado" class="form-select">
                        <option value="todos" {{ request('autovaluado', 'todos') === 'todos' ? 'selected' : '' }}>-- Todos --</option>
                        <option value="si" {{ request('autovaluado') === 'si' ? 'selected' : '' }}>Sí (Auto-preciado)</option>
                        <option value="no" {{ request('autovaluado') === 'no' ? 'selected' : '' }}>No (Manual)</option>
                    </select>
                </div>
                <div class="{{ (auth()->check() && auth()->user()->getPbiRoleType() === 'super_admin') ? 'col-md-1' : 'col-md-2' }} d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100 fw-bold text-nowrap">
                        <i class="bi bi-funnel-fill me-1"></i> Filtrar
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
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2" id="badge-total-categorias">0 categorías</span>
                            <button type="button" class="btn btn-outline-success btn-sm fw-semibold" id="btn-exportar-categorias-piso" title="Exportar detalle de categorías a Excel (.xlsx)">
                                <i class="bi bi-file-earmark-excel me-1"></i> Exportar Excel
                            </button>
                        </div>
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
                <div class="card-header bg-white border-0 pt-4 px-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h5 class="fw-bold mb-0">Ranking: Artículos más añejos en piso</h5>
                    <button type="button" class="btn btn-outline-success btn-sm fw-semibold" id="btn-exportar-anejos-piso" title="Exportar ranking de artículos más añejos a Excel (.xlsx)">
                        <i class="bi bi-file-earmark-excel me-1"></i> Exportar Excel
                    </button>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th class="ps-4 py-3 text-uppercase text-muted small fw-bold">Artículo</th>
                                    <th class="py-3 text-uppercase text-muted small fw-bold">Familia</th>
                                    <th class="py-3 text-uppercase text-muted small fw-bold">Sucursal</th>
                                    <th class="py-3 text-uppercase text-muted small fw-bold text-center">Autovaluado</th>
                                    <th class="py-3 text-uppercase text-muted small fw-bold text-end">Valor Inv.</th>
                                    <th class="pe-4 py-3 text-uppercase text-muted small fw-bold text-center">Días en Piso</th>
                                </tr>
                            </thead>
                            <tbody id="top-articulos-body">
                                <tr><td colspan="6" class="text-center text-muted py-3">Cargando datos...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- SEGUIMIENTO DE MERCANCÍA QUE SE PRECIA SOLA (AUTOVALUADOS) -->
    <div class="row mb-4" id="seccion-autovaluados">
        <div class="col-12">
            <div class="card shadow-sm border-0 rounded-3 border-top border-primary border-3">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div>
                            <span class="badge bg-primary bg-opacity-10 text-primary me-2">
                                <i class="bi bi-stars me-1"></i>Auto-Preciado / Autovaluado
                            </span>
                            <h5 class="fw-bold text-dark d-inline mb-0">Seguimiento de Mercancía que se Precia Sola</h5>
                            <div class="text-muted small mt-1">
                                Control de piezas autovaluadas por fecha de salida a vitrina: cuántas salieron, cuántas ya se vendieron y cuántas siguen en piso con sus días en vitrina.
                            </div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="input-group input-group-sm" style="width: auto;">
                                <span class="input-group-text bg-light fw-semibold text-muted">Autovaluado</span>
                                <select id="filtro-auto-piso-seccion" class="form-select form-select-sm fw-semibold">
                                    <option value="si" selected>Sí</option>
                                    <option value="no">No</option>
                                    <option value="todos">Todos</option>
                                </select>
                            </div>
                            <button type="button" class="btn btn-outline-success btn-sm fw-semibold" id="btn-exportar-auto-piso">
                                <i class="bi bi-file-earmark-excel me-1"></i> Exportar Excel
                            </button>
                        </div>
                    </div>

                    <!-- 5 KPIs de Cohorte Autovaluada -->
                    <div class="row g-2">
                        <div class="col-6 col-md-4 col-xl">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <small class="text-muted text-uppercase fw-bold d-block" style="font-size: 0.68rem;">Salieron a Vitrina</small>
                                <div class="d-flex align-items-baseline gap-2 mt-1">
                                    <span class="fw-bold text-dark fs-4 num-cell" id="auto-kpi-salieron">0</span>
                                    <small class="text-muted">piezas</small>
                                </div>
                                <small class="text-muted num-cell d-block" id="auto-kpi-salieron-val">Precio auto: $0.00</small>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-xl">
                            <div class="p-3 rounded-3 bg-success bg-opacity-10 border border-success border-opacity-25 h-100">
                                <small class="text-success text-uppercase fw-bold d-block" style="font-size: 0.68rem;">Vendidas (de esas)</small>
                                <div class="d-flex align-items-baseline gap-2 mt-1">
                                    <span class="fw-bold text-success fs-4 num-cell" id="auto-kpi-vendidas">0</span>
                                    <span class="badge bg-success rounded-pill" id="auto-kpi-pct-vendidas">0%</span>
                                </div>
                                <small class="text-success num-cell d-block" id="auto-kpi-vendidas-sub">$0.00 • Prom: 0 d</small>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-xl">
                            <div class="p-3 rounded-3 bg-warning bg-opacity-10 border border-warning border-opacity-25 h-100">
                                <small class="text-warning-emphasis text-uppercase fw-bold d-block" style="font-size: 0.68rem;">Quedan en Piso de Venta</small>
                                <div class="d-flex align-items-baseline gap-2 mt-1">
                                    <span class="fw-bold text-dark fs-4 num-cell" id="auto-kpi-en-piso">0</span>
                                    <small class="text-muted fw-semibold num-cell" id="auto-kpi-dias-vitrina">Prom: 0 d en vitrina</small>
                                </div>
                                <small class="text-muted num-cell d-block" id="auto-kpi-piso-val">Valor vitrina: $0.00</small>
                            </div>
                        </div>
                        <div class="col-6 col-md-6 col-xl">
                            <div class="p-3 rounded-3 bg-info bg-opacity-10 border border-info border-opacity-25 h-100">
                                <small class="text-info-emphasis text-uppercase fw-bold d-block" style="font-size: 0.68rem;">Apartadas</small>
                                <div class="d-flex align-items-baseline gap-2 mt-1">
                                    <span class="fw-bold text-dark fs-4 num-cell" id="auto-kpi-apartadas">0</span>
                                    <small class="text-muted">piezas</small>
                                </div>
                                <small class="text-muted d-block">Separadas en sucursal</small>
                            </div>
                        </div>
                        <div class="col-12 col-md-6 col-xl">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <small class="text-muted text-uppercase fw-bold d-block" style="font-size: 0.68rem;">Rescatadas / Otras</small>
                                <div class="d-flex align-items-baseline gap-2 mt-1">
                                    <span class="fw-bold text-secondary fs-4 num-cell" id="auto-kpi-rescatadas">0</span>
                                    <small class="text-muted">piezas</small>
                                </div>
                                <small class="text-muted d-block">Refrendo / Desempeño / Bajas</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card-body p-4">
                    <!-- TABLA 1: RESUMEN POR FECHA DE SALIDA -->
                    <div class="mb-4">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div>
                                <h6 class="fw-bold text-dark mb-0">
                                    <i class="bi bi-calendar3 text-primary me-1"></i> Resumen por Fecha de Salida a Vitrina
                                </h6>
                                <small class="text-muted">Haz clic en cualquier fecha para filtrar el detalle de piezas de ese día</small>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill d-none" id="btn-limpiar-fecha-auto">
                                    <i class="bi bi-x-circle me-1"></i> Mostrar todas las fechas
                                </button>
                                <button type="button" class="btn btn-outline-success btn-sm fw-semibold" id="btn-exportar-auto-fechas" title="Exportar resumen por fecha a Excel (.xlsx)">
                                    <i class="bi bi-file-earmark-excel me-1"></i> Exportar Excel
                                </button>
                            </div>
                        </div>
                        <div class="table-responsive border rounded-3" style="max-height: 260px; overflow-y: auto;">
                            <table class="table table-hover table-piso mb-0">
                                <thead>
                                    <tr>
                                        <th>Fecha de Salida</th>
                                        <th class="text-center">Salieron</th>
                                        <th class="text-center">Vendidas</th>
                                        <th style="width: 130px;">% Vendido</th>
                                        <th class="text-center">Quedan en Piso</th>
                                        <th class="text-center">Apartadas</th>
                                        <th class="text-center">Rescatadas</th>
                                        <th class="text-center">Prom. Días Vitrina</th>
                                        <th class="text-end">Valor en Piso</th>
                                        <th class="text-end">Valor Vendido</th>
                                    </tr>
                                </thead>
                                <tbody id="tbody-auto-por-fecha">
                                    <tr>
                                        <td colspan="10" class="text-center text-muted py-4">Cargando resumen por fecha...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- TABLA 2: DETALLE PIEZA POR PIEZA -->
                    <div>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <h6 class="fw-bold text-dark mb-0">
                                    <i class="bi bi-box-seam text-warning me-1"></i> Detalle de Piezas Autovaluadas
                                </h6>
                                <span class="badge bg-primary bg-opacity-10 text-primary" id="badge-auto-piezas-count">0 piezas</span>
                                <span class="badge bg-info text-dark d-none" id="badge-auto-fecha-activa"></span>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <div class="btn-group btn-group-sm" role="group">
                                    <button type="button" class="btn btn-outline-secondary active btn-auto-est" data-est="todas">Todas</button>
                                    <button type="button" class="btn btn-outline-warning btn-auto-est" data-est="en_piso">En Piso</button>
                                    <button type="button" class="btn btn-outline-success btn-auto-est" data-est="vendida">Vendidas</button>
                                    <button type="button" class="btn btn-outline-info btn-auto-est" data-est="apartada">Apartadas</button>
                                    <button type="button" class="btn btn-outline-dark btn-auto-est" data-est="rescatada">Rescatadas</button>
                                </div>
                                <div class="input-group input-group-sm" style="width: 230px;">
                                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                    <input type="text" class="form-control" id="buscador-auto-piezas" placeholder="Buscar prenda, marca, código...">
                                </div>
                                <button type="button" class="btn btn-outline-success btn-sm fw-semibold" id="btn-exportar-auto-piezas" title="Exportar detalle de piezas a Excel (.xlsx)">
                                    <i class="bi bi-file-earmark-excel me-1"></i> Exportar Excel
                                </button>
                            </div>
                        </div>

                        <div class="table-responsive border rounded-3" style="max-height: 430px; overflow-y: auto;">
                            <table class="table table-hover table-piso mb-0">
                                <thead>
                                    <tr>
                                        <th>Sucursal</th>
                                        <th class="text-center">Fecha Salida</th>
                                        <th>Artículo / Código</th>
                                        <th class="text-center">Autovaluado</th>
                                        <th class="text-center">Estatus Actual</th>
                                        <th class="text-center">Días en Vitrina</th>
                                        <th class="text-end">Préstamo / Avalúo</th>
                                        <th class="text-end">Precio Auto</th>
                                        <th class="text-end">Vendido / Utilidad</th>
                                        <th>Observaciones</th>
                                    </tr>
                                </thead>
                                <tbody id="tbody-auto-piezas">
                                    <tr>
                                        <td colspan="10" class="text-center text-muted py-4">Cargando piezas autovaluadas...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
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
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        'use strict';

        let distribucionAntiguedadChart = null;
        let valorSucursalChart = null;
        let distribucionCategoriaChart = null;
        let currentCatMetric = 'valor';
        let currentCatFamily = 'todas';
        let cachedCategorias = [];
        let cachedTopArticulos = [];
        let cachedChartCategorias = null;

        // Estado para Mercancía Autovaluada
        let cachedAutoPorFecha = [];
        let cachedAutoPiezas = [];
        let filtroAutoEstado = 'todas';
        let filtroAutoFecha = '';

        const formatter = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
        const numberFormatter = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: 0 });

        const overlay = document.getElementById('loading-overlay');
        const dashboard = document.getElementById('dashboard-content');
        const form = document.getElementById('filter-form');
        const selectAutovaluadoGlobal = document.getElementById('autovaluado');
        const selectAutoPisoSeccion = document.getElementById('filtro-auto-piso-seccion');
        const sucursalHiddenInput = document.getElementById('sucursal_id');

        // ============================================================
        // SELECTOR MÚLTIPLE DE SUCURSALES (Estilo Inicio)
        // ============================================================
        const checkSucAll = document.getElementById('check-suc-all');
        const branchCheckboxes = document.querySelectorAll('.check-sucursal');
        const dropdownSucursalContainer = document.getElementById('dropdown-sucursal-container');
        const dropdownSucursalesBtn = document.getElementById('dropdownSucursalesBtn');
        const dropdownSucursalesMenu = document.getElementById('dropdownSucursalesMenu');
        const dropdownSucursalesLabel = document.getElementById('dropdownSucursalesLabel');
        const badgeSucursalesCount = document.getElementById('badge-sucursales-count');
        const searchSucursalesInput = document.getElementById('search-sucursales-input');
        const btnSelectAllSucursales = document.getElementById('btn-select-all-sucursales');
        const btnClearSucursales = document.getElementById('btn-clear-sucursales');

        function getSelectedSucursalesInfo() {
            const checked = Array.from(branchCheckboxes).filter(cb => cb.checked);
            if (checked.length === 0 || (checkSucAll && checkSucAll.checked)) {
                return {
                    isAll: true,
                    ids: [],
                    names: ['Todas las Sucursales'],
                    param: '',
                    count: branchCheckboxes.length
                };
            }
            const ids = checked.map(cb => cb.value);
            const names = checked.map(cb => cb.getAttribute('data-nombre') || cb.value);
            return {
                isAll: false,
                ids: ids,
                names: names,
                param: ids.join(','),
                count: checked.length
            };
        }

        function updateSucursalesDropdownUI() {
            const info = getSelectedSucursalesInfo();
            if (sucursalHiddenInput) {
                sucursalHiddenInput.value = info.param;
            }
            if (info.isAll) {
                if (dropdownSucursalesLabel) dropdownSucursalesLabel.textContent = '-- Todas las Sucursales --';
                if (badgeSucursalesCount) {
                    badgeSucursalesCount.textContent = 'Todas';
                    badgeSucursalesCount.className = 'badge bg-primary-subtle text-primary border border-primary-subtle py-0 px-2 fw-semibold';
                }
            } else if (info.count === 1) {
                if (dropdownSucursalesLabel) dropdownSucursalesLabel.textContent = info.names[0];
                if (badgeSucursalesCount) {
                    badgeSucursalesCount.textContent = '1 selec.';
                    badgeSucursalesCount.className = 'badge bg-primary text-white border-0 py-0 px-2 fw-semibold';
                }
            } else if (info.count === 2) {
                if (dropdownSucursalesLabel) dropdownSucursalesLabel.textContent = info.names.join(', ');
                if (badgeSucursalesCount) {
                    badgeSucursalesCount.textContent = '2 selec.';
                    badgeSucursalesCount.className = 'badge bg-primary text-white border-0 py-0 px-2 fw-semibold';
                }
            } else {
                if (dropdownSucursalesLabel) dropdownSucursalesLabel.textContent = `${info.count} sucursales seleccionadas`;
                if (badgeSucursalesCount) {
                    badgeSucursalesCount.textContent = `${info.count} selec.`;
                    badgeSucursalesCount.className = 'badge bg-primary text-white border-0 py-0 px-2 fw-semibold';
                }
            }
        }

        if (dropdownSucursalesBtn && dropdownSucursalesMenu) {
            dropdownSucursalesBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const isOpen = dropdownSucursalesMenu.classList.contains('show');
                if (isOpen) {
                    dropdownSucursalesMenu.classList.remove('show');
                    dropdownSucursalesBtn.setAttribute('aria-expanded', 'false');
                } else {
                    dropdownSucursalesMenu.classList.add('show');
                    dropdownSucursalesBtn.setAttribute('aria-expanded', 'true');
                    if (searchSucursalesInput) {
                        setTimeout(() => searchSucursalesInput.focus(), 50);
                    }
                }
            });

            dropdownSucursalesMenu.addEventListener('click', function (e) {
                e.stopPropagation();
            });

            document.addEventListener('click', function (e) {
                if (dropdownSucursalContainer && !dropdownSucursalContainer.contains(e.target)) {
                    dropdownSucursalesMenu.classList.remove('show');
                    dropdownSucursalesBtn.setAttribute('aria-expanded', 'false');
                }
            });
        }

        if (checkSucAll) {
            checkSucAll.addEventListener('change', function () {
                if (this.checked) {
                    branchCheckboxes.forEach(cb => cb.checked = false);
                } else {
                    const anyChecked = Array.from(branchCheckboxes).some(cb => cb.checked);
                    if (!anyChecked) this.checked = true;
                }
                updateSucursalesDropdownUI();
            });
        }

        branchCheckboxes.forEach(cb => {
            cb.addEventListener('change', function () {
                if (this.checked && checkSucAll) {
                    checkSucAll.checked = false;
                }
                const checkedCount = Array.from(branchCheckboxes).filter(c => c.checked).length;
                if (checkedCount === 0 && checkSucAll) {
                    checkSucAll.checked = true;
                } else if (checkedCount === branchCheckboxes.length && checkSucAll) {
                    checkSucAll.checked = true;
                    branchCheckboxes.forEach(c => c.checked = false);
                }
                updateSucursalesDropdownUI();
            });
        });

        if (btnSelectAllSucursales) {
            btnSelectAllSucursales.addEventListener('click', function () {
                if (checkSucAll) checkSucAll.checked = true;
                branchCheckboxes.forEach(cb => cb.checked = false);
                updateSucursalesDropdownUI();
            });
        }

        if (btnClearSucursales) {
            btnClearSucursales.addEventListener('click', function () {
                if (checkSucAll) checkSucAll.checked = true;
                branchCheckboxes.forEach(cb => cb.checked = false);
                updateSucursalesDropdownUI();
            });
        }

        if (searchSucursalesInput) {
            searchSucursalesInput.addEventListener('input', function () {
                const q = this.value.toLowerCase().trim();
                document.querySelectorAll('.sucursal-check-item[data-nombre]').forEach(item => {
                    const name = item.getAttribute('data-nombre') || '';
                    item.style.display = name.includes(q) ? '' : 'none';
                });
            });
        }

        updateSucursalesDropdownUI();

        loadData();

        form.addEventListener('submit', function(e) {
            e.preventDefault();
            if (dropdownSucursalesMenu) {
                dropdownSucursalesMenu.classList.remove('show');
                if (dropdownSucursalesBtn) dropdownSucursalesBtn.setAttribute('aria-expanded', 'false');
            }
            loadData();
        });

        if (selectAutovaluadoGlobal) {
            selectAutovaluadoGlobal.addEventListener('change', function() {
                if (selectAutoPisoSeccion && (this.value === 'si' || this.value === 'no')) {
                    selectAutoPisoSeccion.value = this.value;
                }
                loadData();
            });
        }

        if (selectAutoPisoSeccion) {
            selectAutoPisoSeccion.addEventListener('change', function() {
                loadAutovaluados();
            });
        }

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
                    loadAutovaluados();
                });
        }

        function loadAutovaluados() {
            const tbodyFecha = document.getElementById('tbody-auto-por-fecha');
            const tbodyPiezas = document.getElementById('tbody-auto-piezas');
            if (tbodyFecha) {
                tbodyFecha.innerHTML = '<tr><td colspan="10" class="text-center text-muted py-4"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Cargando mercancía autovaluada...</td></tr>';
            }
            if (tbodyPiezas) {
                tbodyPiezas.innerHTML = '<tr><td colspan="10" class="text-center text-muted py-4"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Cargando piezas...</td></tr>';
            }

            const formData = new FormData(form);
            if (selectAutoPisoSeccion) {
                formData.set('autovaluado_seccion', selectAutoPisoSeccion.value || 'si');
            }
            const urlParams = new URLSearchParams(formData).toString();

            fetch(`{{ route('inventario-piso.autovaluados') }}?${urlParams}`, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
                .then(r => {
                    if (!r.ok) throw new Error(`HTTP ${r.status}`);
                    return r.json();
                })
                .then(data => {
                    const res = data.resumen || {};
                    cachedAutoPorFecha = data.por_fecha || [];
                    cachedAutoPiezas = data.piezas || [];
                    filtroAutoFecha = '';

                    updateElementText('auto-kpi-salieron', numberFormatter.format(res.total_salieron || 0));
                    updateElementText('auto-kpi-salieron-val', `Precio auto: ${formatter.format(res.valor_salieron_precio || 0)}`);

                    updateElementText('auto-kpi-vendidas', numberFormatter.format(res.vendidas || 0));
                    updateElementText('auto-kpi-pct-vendidas', `${Number(res.pct_vendidas || 0).toFixed(1)}%`);
                    updateElementText('auto-kpi-vendidas-sub', `${formatter.format(res.valor_vendido || 0)} • Prom: ${Number(res.prom_dias_venta || 0).toFixed(1)} d`);

                    updateElementText('auto-kpi-en-piso', numberFormatter.format(res.en_piso || 0));
                    updateElementText('auto-kpi-dias-vitrina', `Prom: ${Number(res.prom_dias_vitrina || 0).toFixed(1)} d en vitrina`);
                    updateElementText('auto-kpi-piso-val', `Valor vitrina: ${formatter.format(res.valor_piso_precio || 0)}`);
                    updateElementText('badge-shortcut-auto-piso', `${numberFormatter.format(res.en_piso || 0)} en piso`);

                    updateElementText('auto-kpi-apartadas', numberFormatter.format(res.apartadas || 0));
                    updateElementText('auto-kpi-rescatadas', numberFormatter.format((res.rescatadas || 0) + (res.otras || 0)));

                    renderAutoPorFecha();
                    renderAutoPiezas();
                })
                .catch(err => {
                    console.error('Error cargando mercancía autovaluada:', err);
                    if (tbodyFecha) tbodyFecha.innerHTML = '<tr><td colspan="10" class="text-center text-danger py-4">Error al cargar resumen por fecha.</td></tr>';
                    if (tbodyPiezas) tbodyPiezas.innerHTML = '<tr><td colspan="10" class="text-center text-danger py-4">Error al cargar piezas autovaluadas.</td></tr>';
                });
        }

        function renderAutoPorFecha() {
            const tbody = document.getElementById('tbody-auto-por-fecha');
            const btnReset = document.getElementById('btn-limpiar-fecha-auto');
            if (!tbody) return;

            if (btnReset) {
                btnReset.classList.toggle('d-none', !filtroAutoFecha);
            }

            if (!cachedAutoPorFecha.length) {
                tbody.innerHTML = '<tr><td colspan="10" class="text-center text-muted py-4">No salieron piezas autovaluadas a vitrina en el periodo seleccionado.</td></tr>';
                return;
            }

            let html = '';
            cachedAutoPorFecha.forEach(f => {
                const isActive = filtroAutoFecha === f.fecha;
                const pct = Math.min(100, Math.max(0, Number(f.pct_vendidas || 0)));
                const diasProm = Number(f.prom_dias_vitrina || 0);
                const diasBadge = f.en_piso === 0
                    ? '<span class="text-muted small">-</span>'
                    : `<span class="badge ${diasProm > 60 ? 'bg-danger-subtle text-danger-emphasis border border-danger-subtle' : (diasProm > 30 ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-success-subtle text-success-emphasis border border-success-subtle')} rounded-pill px-2 py-1 fw-semibold">${diasProm.toFixed(0)} d</span>`;

                html += `
                    <tr class="cursor-pointer ${isActive ? 'row-fecha-active' : ''}" data-fecha="${f.fecha}" title="Clic para filtrar piezas del ${f.fecha_formato}">
                        <td class="fw-bold text-dark num-cell">
                            <i class="bi bi-calendar-event text-primary me-1"></i>${escapeHtml(f.fecha_formato)}
                        </td>
                        <td class="text-center fw-bold num-cell">${numberFormatter.format(f.salieron)}</td>
                        <td class="text-center fw-bold text-success num-cell">${numberFormatter.format(f.vendidas)}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="progress flex-grow-1" style="height: 6px;">
                                    <div class="progress-bar bg-success" style="width: ${pct}%"></div>
                                </div>
                                <span class="small fw-semibold text-secondary num-cell" style="min-width: 38px;">${pct.toFixed(1)}%</span>
                            </div>
                        </td>
                        <td class="text-center fw-bold text-warning-emphasis num-cell">${numberFormatter.format(f.en_piso)}</td>
                        <td class="text-center text-info-emphasis fw-semibold num-cell">${numberFormatter.format(f.apartadas)}</td>
                        <td class="text-center text-muted num-cell">${numberFormatter.format((f.rescatadas || 0) + (f.otras || 0))}</td>
                        <td class="text-center num-cell">${diasBadge}</td>
                        <td class="text-end fw-semibold num-cell">${formatter.format(f.valor_piso || 0)}</td>
                        <td class="text-end fw-bold text-success num-cell">${formatter.format(f.valor_vendido || 0)}</td>
                    </tr>
                `;
            });
            tbody.innerHTML = html;

            tbody.querySelectorAll('tr[data-fecha]').forEach(tr => {
                tr.addEventListener('click', function () {
                    const f = this.getAttribute('data-fecha');
                    filtroAutoFecha = (filtroAutoFecha === f) ? '' : f;
                    renderAutoPorFecha();
                    renderAutoPiezas();
                });
            });
        }

        function getAutoPiezasFiltradas() {
            const q = (document.getElementById('buscador-auto-piezas')?.value || '').toLowerCase().trim();
            return cachedAutoPiezas.filter(p => {
                if (filtroAutoFecha && p.fecha_salida !== filtroAutoFecha) return false;
                if (filtroAutoEstado === 'rescatada') {
                    if (p.estado_grupo !== 'rescatada' && p.estado_grupo !== 'otra') return false;
                } else if (filtroAutoEstado !== 'todas') {
                    if (p.estado_grupo !== filtroAutoEstado) return false;
                }
                if (q) {
                    const hit = (p.sucursal && p.sucursal.toLowerCase().includes(q)) ||
                        (p.prenda && p.prenda.toLowerCase().includes(q)) ||
                        (p.marca && p.marca.toLowerCase().includes(q)) ||
                        (p.modelo && p.modelo.toLowerCase().includes(q)) ||
                        (p.codigo && p.codigo.toLowerCase().includes(q)) ||
                        (p.nserie && p.nserie.toLowerCase().includes(q)) ||
                        String(p.contrato || '').includes(q);
                    if (!hit) return false;
                }
                return true;
            });
        }

        function renderAutoPiezas() {
            const tbody = document.getElementById('tbody-auto-piezas');
            const badgeCount = document.getElementById('badge-auto-piezas-count');
            const badgeFecha = document.getElementById('badge-auto-fecha-activa');
            if (!tbody) return;

            const rows = getAutoPiezasFiltradas();
            if (badgeCount) {
                badgeCount.textContent = `${numberFormatter.format(rows.length)} ${rows.length === 1 ? 'pieza' : 'piezas'}`;
            }
            if (badgeFecha) {
                if (filtroAutoFecha) {
                    const matchF = cachedAutoPorFecha.find(x => x.fecha === filtroAutoFecha);
                    badgeFecha.classList.remove('d-none');
                    badgeFecha.textContent = `Fecha: ${matchF ? matchF.fecha_formato : filtroAutoFecha}`;
                } else {
                    badgeFecha.classList.add('d-none');
                    badgeFecha.textContent = '';
                }
            }

            if (!rows.length) {
                tbody.innerHTML = '<tr><td colspan="10" class="text-center text-muted py-4">No se encontraron piezas con los filtros seleccionados.</td></tr>';
                return;
            }

            let html = '';
            rows.forEach(p => {
                let badgeEst = '<span class="badge bg-secondary">OTRA</span>';
                if (p.estado_grupo === 'en_piso') {
                    badgeEst = '<span class="badge bg-warning text-dark">EN PISO DE VENTA</span>';
                } else if (p.estado_grupo === 'vendida') {
                    badgeEst = `<span class="badge bg-success">${escapeHtml(p.estado_label)}</span>`;
                } else if (p.estado_grupo === 'apartada') {
                    badgeEst = '<span class="badge bg-info text-dark">APARTADA</span>';
                } else if (p.estado_grupo === 'rescatada') {
                    badgeEst = `<span class="badge bg-light text-secondary border">${escapeHtml(p.estado_label)}</span>`;
                }

                let diasHtml = '<span class="text-muted">-</span>';
                if (p.estado_grupo === 'en_piso' || p.estado_grupo === 'apartada') {
                    const d = Number(p.dias_vitrina || 0);
                    const cls = d > 60
                        ? 'bg-danger-subtle text-danger-emphasis border border-danger-subtle'
                        : (d > 30
                            ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'
                            : (d > 15
                                ? 'bg-info-subtle text-info-emphasis border border-info-subtle'
                                : 'bg-success-subtle text-success-emphasis border border-success-subtle'));
                    diasHtml = `<span class="badge ${cls} rounded-pill px-2 py-1 fw-semibold">${d} ${d === 1 ? 'día' : 'días'}</span>`;
                } else if (p.estado_grupo === 'vendida') {
                    const dv = p.dias_venta !== null && p.dias_venta !== undefined ? `${p.dias_venta} d` : '-';
                    diasHtml = `<div class="fw-semibold text-success small">Vendida en ${dv}</div><div class="small text-muted">${escapeHtml(p.f_venta_formato)}</div>`;
                }

                const marcaMod = [p.marca, p.modelo].filter(Boolean).join(' • ');
                const vendidoHtml = p.estado_grupo === 'vendida'
                    ? `<div class="fw-bold text-success">${formatter.format(p.venta_total || 0)}</div><div class="small ${p.utilidad >= 0 ? 'text-primary' : 'text-danger'}">Ut: ${formatter.format(p.utilidad || 0)}</div>`
                    : `<div class="text-muted small">Sin vender</div>`;

                const autoBadge = Number(p.autovaluado || 0) === 1
                    ? '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 rounded-pill px-2"><i class="bi bi-stars me-1"></i>Sí</span>'
                    : '<span class="badge bg-light text-secondary border rounded-pill px-2">No</span>';

                html += `
                    <tr>
                        <td class="fw-semibold num-cell">${escapeHtml(p.sucursal)}</td>
                        <td class="text-center num-cell fw-semibold">${escapeHtml(p.fecha_salida_formato)}</td>
                        <td>
                            <div class="fw-bold text-dark">${escapeHtml(p.prenda)}</div>
                            ${marcaMod ? `<div class="small text-muted">${escapeHtml(marcaMod)}</div>` : ''}
                            <div class="small font-monospace text-secondary">
                                ${escapeHtml(p.codigo || ('ID ' + p.cod_varios))}${p.contrato ? ` • Cont: ${p.contrato}` : ''}
                            </div>
                        </td>
                        <td class="text-center num-cell">${autoBadge}</td>
                        <td class="text-center num-cell">${badgeEst}</td>
                        <td class="text-center num-cell">${diasHtml}</td>
                        <td class="text-end num-cell">
                            <div class="fw-semibold">${formatter.format(p.prestamo || 0)}</div>
                            <div class="small text-muted">Aval: ${formatter.format(p.avaluo || 0)}</div>
                        </td>
                        <td class="text-end fw-bold text-dark num-cell">${formatter.format(p.precio_auto || 0)}</td>
                        <td class="text-end num-cell">${vendidoHtml}</td>
                        <td>
                            <span class="obs-truncate small text-muted" title="${escapeHtml(p.observaciones || '')}">${escapeHtml(p.observaciones || '-')}</span>
                        </td>
                    </tr>
                `;
            });
            tbody.innerHTML = html;
        }

        // Eventos filtros y exportación de Mercancía Autovaluada
        document.querySelectorAll('.btn-auto-est').forEach(btn => {
            btn.addEventListener('click', function () {
                document.querySelectorAll('.btn-auto-est').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                filtroAutoEstado = this.getAttribute('data-est');
                renderAutoPiezas();
            });
        });

        const buscadorAutoPiezas = document.getElementById('buscador-auto-piezas');
        if (buscadorAutoPiezas) {
            buscadorAutoPiezas.addEventListener('input', renderAutoPiezas);
        }

        const btnLimpiarFechaAuto = document.getElementById('btn-limpiar-fecha-auto');
        if (btnLimpiarFechaAuto) {
            btnLimpiarFechaAuto.addEventListener('click', function () {
                filtroAutoFecha = '';
                renderAutoPorFecha();
                renderAutoPiezas();
            });
        }

        // ============================================================
        // UTILIDAD DE EXPORTACIÓN A EXCEL (.xlsx) CON FALLBACK CSV
        // ============================================================
        function getDateRangeSuffix() {
            const fi = document.getElementById('fecha_inicio')?.value || '';
            const ff = document.getElementById('fecha_fin')?.value || '';
            return (fi && ff) ? `${fi}_al_${ff}` : new Date().toISOString().split('T')[0];
        }

        function exportSheetsToExcel(sheets, filenameBase) {
            const validSheets = sheets.filter(s => Array.isArray(s.rows) && s.rows.length > 0);
            if (!validSheets.length) {
                alert('No hay datos para exportar con los filtros seleccionados.');
                return;
            }

            if (typeof XLSX !== 'undefined') {
                const wb = XLSX.utils.book_new();
                validSheets.forEach(s => {
                    const ws = XLSX.utils.json_to_sheet(s.rows);
                    const keys = Object.keys(s.rows[0] || {});
                    ws['!cols'] = keys.map(k => {
                        let maxLen = k.length;
                        s.rows.slice(0, 200).forEach(r => {
                            const len = String(r[k] ?? '').length;
                            if (len > maxLen) maxLen = len;
                        });
                        return { wch: Math.min(42, Math.max(12, maxLen + 3)) };
                    });
                    const safeName = String(s.name || 'Datos').replace(/[\\/?*[\]:]/g, '').substring(0, 31) || 'Datos';
                    XLSX.utils.book_append_sheet(wb, ws, safeName);
                });
                XLSX.writeFile(wb, `${filenameBase}_${getDateRangeSuffix()}.xlsx`);
                return;
            }

            // Fallback CSV si SheetJS no cargó
            const first = validSheets[0].rows;
            const headers = Object.keys(first[0]);
            const escCsv = (val) => `"${String(val ?? '').replace(/"/g, '""')}"`;
            const csvRows = first.map(r => headers.map(h => escCsv(r[h])).join(','));
            const csvContent = '\uFEFF' + [headers.map(escCsv).join(','), ...csvRows].join('\r\n');
            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `${filenameBase}_${getDateRangeSuffix()}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }

        function buildAutoFechasExportRows() {
            return cachedAutoPorFecha.map(f => ({
                'Fecha Salida': f.fecha_formato,
                'Salieron': Number(f.salieron || 0),
                'Vendidas': Number(f.vendidas || 0),
                '% Vendido': Number(Number(f.pct_vendidas || 0).toFixed(1)),
                'Quedan en Piso': Number(f.en_piso || 0),
                'Apartadas': Number(f.apartadas || 0),
                'Rescatadas': Number((f.rescatadas || 0) + (f.otras || 0)),
                'Prom. Días Vitrina': f.en_piso > 0 ? Number(Number(f.prom_dias_vitrina || 0).toFixed(1)) : 0,
                'Valor en Piso ($)': Number(Number(f.valor_piso || 0).toFixed(2)),
                'Valor Vendido ($)': Number(Number(f.valor_vendido || 0).toFixed(2))
            }));
        }

        function buildAutoPiezasExportRows() {
            return getAutoPiezasFiltradas().map(p => ({
                'Sucursal': p.sucursal || '',
                'Fecha Salida Vitrina': p.fecha_salida_formato || '',
                'Contrato': p.contrato || '',
                'ID Art.': p.cod_varios || '',
                'Código': p.codigo || '',
                'Prenda': p.prenda || '',
                'Marca': p.marca || '',
                'Modelo': p.modelo || '',
                'No. Serie': p.nserie || '',
                'Autovaluado': p.autovaluado_label || (Number(p.autovaluado || 0) === 1 ? 'Sí' : 'No'),
                'Estatus Actual': p.estado_label || '',
                'Días en Vitrina': (p.dias_vitrina !== null && p.dias_vitrina !== undefined) ? Number(p.dias_vitrina) : '',
                'Fecha Venta': p.f_venta_formato || '',
                'Vendedor': p.vendedor || '',
                'Préstamo ($)': Number(Number(p.prestamo || 0).toFixed(2)),
                'Avalúo ($)': Number(Number(p.avaluo || 0).toFixed(2)),
                'Precio Auto ($)': Number(Number(p.precio_auto || 0).toFixed(2)),
                'Total Vendido ($)': Number(Number(p.venta_total || 0).toFixed(2)),
                'Utilidad ($)': Number(Number(p.utilidad || 0).toFixed(2)),
                'Observaciones': p.observaciones || ''
            }));
        }

        // Botón general de la sección Seguimiento Autovaluados (exporta ambas hojas en un solo Excel)
        const btnExportAutoPiso = document.getElementById('btn-exportar-auto-piso');
        if (btnExportAutoPiso) {
            btnExportAutoPiso.addEventListener('click', function () {
                exportSheetsToExcel([
                    { name: 'Resumen por Fecha', rows: buildAutoFechasExportRows() },
                    { name: 'Detalle de Piezas', rows: buildAutoPiezasExportRows() }
                ], 'Seguimiento_Mercancia_Autovaluada');
            });
        }

        // Botón Excel de Tabla 1: Resumen por Fecha de Salida a Vitrina
        const btnExportAutoFechas = document.getElementById('btn-exportar-auto-fechas');
        if (btnExportAutoFechas) {
            btnExportAutoFechas.addEventListener('click', function () {
                exportSheetsToExcel([
                    { name: 'Resumen por Fecha', rows: buildAutoFechasExportRows() }
                ], 'Resumen_Fecha_Salida_Vitrina');
            });
        }

        // Botón Excel de Tabla 2: Detalle de Piezas Autovaluadas
        const btnExportAutoPiezas = document.getElementById('btn-exportar-auto-piezas');
        if (btnExportAutoPiezas) {
            btnExportAutoPiezas.addEventListener('click', function () {
                exportSheetsToExcel([
                    { name: 'Detalle de Piezas', rows: buildAutoPiezasExportRows() }
                ], 'Detalle_Piezas_Autovaluadas');
            });
        }

        // Botón Excel de Tabla: Detalle de Categorías en Piso de Venta
        const btnExportCategorias = document.getElementById('btn-exportar-categorias-piso');
        if (btnExportCategorias) {
            btnExportCategorias.addEventListener('click', function () {
                const q = (document.getElementById('buscador-categorias-piso')?.value || '').toLowerCase().trim();
                const filtradas = cachedCategorias.filter(item => {
                    if (currentCatFamily !== 'todas' && item.familia !== currentCatFamily) return false;
                    if (q && !item.categoria.toLowerCase().includes(q) && !item.familia.toLowerCase().includes(q)) return false;
                    return true;
                });
                const rows = filtradas.map((cat, idx) => ({
                    '#': idx + 1,
                    'Categoría': cat.categoria || '',
                    'Familia': cat.familia || '',
                    'Piezas': Number(cat.piezas || 0),
                    '% Piezas': Number(Number(cat.porcentaje_piezas || 0).toFixed(1)),
                    'Valor en Piso ($)': Number(Number(cat.valor || 0).toFixed(2)),
                    '% Valor': Number(Number(cat.porcentaje_valor || 0).toFixed(1)),
                    'Ticket Promedio ($)': Number(Number(cat.ticket_promedio || 0).toFixed(2)),
                    'Antigüedad Prom. (días)': Number(Number(cat.antiguedad_promedio || 0).toFixed(0))
                }));
                exportSheetsToExcel([
                    { name: 'Categorías en Piso', rows }
                ], 'Detalle_Categorias_Piso_Venta');
            });
        }

        // Botón Excel de Tabla: Ranking Artículos más añejos en piso
        const btnExportAnejos = document.getElementById('btn-exportar-anejos-piso');
        if (btnExportAnejos) {
            btnExportAnejos.addEventListener('click', function () {
                const rows = cachedTopArticulos.map((item, idx) => ({
                    '#': idx + 1,
                    'Artículo': item.articulo || item.id || '',
                    'Familia': item.familia || '',
                    'Sucursal': item.sucursal || '',
                    'Autovaluado': Number(item.autovaluado || 0) === 1 ? 'Sí' : 'No',
                    'Valor Inventario ($)': Number(Number(item.valor || 0).toFixed(2)),
                    'Días en Piso': Number(item.dias || 0)
                }));
                exportSheetsToExcel([
                    { name: 'Artículos Más Añejos', rows }
                ], 'Ranking_Articulos_Anejos_Piso');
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
            cachedTopArticulos = data.topArticulosAnejos || [];
            const tbody = document.getElementById('top-articulos-body');
            tbody.innerHTML = '';
            if (data.topArticulosAnejos && data.topArticulosAnejos.length > 0) {
                data.topArticulosAnejos.forEach(item => {
                    const tr = document.createElement('tr');
                    const codPrenda = item.cod_prenda;
                    let badgeClass = item.dias > 150 ? 'bg-dark text-white' : (item.dias > 90 ? 'bg-danger' : (item.dias > 60 ? 'bg-warning text-dark' : 'bg-secondary'));
                    
                    const autoBadgeTop = Number(item.autovaluado || 0) === 1
                        ? '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 rounded-pill px-2"><i class="bi bi-stars me-1"></i>Sí</span>'
                        : '<span class="badge bg-light text-secondary border rounded-pill px-2">No</span>';

                    if (codPrenda) {
                        tr.className = 'cursor-pointer';
                        tr.title = 'Haz clic para ver marcas';
                        tr.innerHTML = `
                            <td class="ps-4 py-3 fw-bold text-dark">
                                <i class="bi bi-info-circle text-primary me-1"></i> ${escapeHtml(item.articulo || item.id)}
                            </td>
                            <td class="py-3 text-muted">${escapeHtml(item.familia)}</td>
                            <td class="py-3">${escapeHtml(item.sucursal)}</td>
                            <td class="py-3 text-center">${autoBadgeTop}</td>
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
                            <td class="py-3 text-center">${autoBadgeTop}</td>
                            <td class="py-3 text-end fw-bold text-success">${formatter.format(item.valor)}</td>
                            <td class="pe-4 py-3 text-center">
                                <span class="badge ${badgeClass} rounded-pill px-3 py-2">${item.dias} días</span>
                            </td>
                        `;
                    }
                    tbody.appendChild(tr);
                });
            } else {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Aún no hay datos para mostrar</td></tr>';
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
                    ? 'bg-danger-subtle text-danger-emphasis border border-danger-subtle'
                    : (antig > 90 ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-success-subtle text-success-emphasis border border-success-subtle');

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
