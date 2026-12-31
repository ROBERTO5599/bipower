<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ResumenEjecutivoController;
use App\Http\Controllers\OperacionesCarteraController;
use App\Http\Controllers\VentasController;
use App\Http\Controllers\InventarioPisoController;
use App\Http\Controllers\InventarioApartadosController;
use App\Http\Controllers\InventarioRematadoController;
use App\Http\Controllers\CaminadoController;
use App\Http\Controllers\InventarioCreditoController;
use App\Http\Controllers\ClientesController;
use App\Http\Controllers\CreditosController;
use App\Http\Controllers\CertificadosController;
use App\Http\Controllers\GastosFinanzasController;
use App\Http\Controllers\BancosController;
use App\Http\Controllers\ColaboradoresController;
use App\Http\Controllers\MetasForecastController;
use App\Http\Controllers\TableroControlController;
use App\Http\Controllers\GraficasController;
use App\Http\Controllers\ReportePagosTarjetaController;
use App\Http\Controllers\ControlCajaArqueosController;
use App\Http\Controllers\BonosComisionesController;
use App\Http\Controllers\CreditoExternoController;
use App\Http\Controllers\TarjetasLealtadController;
use App\Http\Controllers\MysondaController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthenticatedSessionController::class, 'create']);
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

Route::get('/home', [HomeController::class, 'index'])->middleware(['auth'])->name('home');

Route::middleware('auth')->group(function () {
    Route::get('/home/movimientos-data', [HomeController::class, 'getMovimientosData'])->name('home.movimientos-data');
    Route::get('/home/movimientos-tabla', [HomeController::class, 'getMovimientosTabla'])->name('home.movimientos-tabla');
    Route::get('/home/movimientos-export', [HomeController::class, 'exportMovimientosCsv'])->name('home.movimientos-export');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/resumen-ejecutivo', [ResumenEjecutivoController::class, 'index'])->name('resumen-ejecutivo.index');
    Route::get('/resumen-ejecutivo/data', [ResumenEjecutivoController::class, 'data'])->name('resumen-ejecutivo.data');

    Route::get('/operaciones-cartera', [OperacionesCarteraController::class, 'index'])->name('operaciones-cartera.index');
    Route::get('/operaciones-cartera/data', [OperacionesCarteraController::class, 'data'])->name('operaciones-cartera.data');
    Route::get('/operaciones-cartera/top-marcas', [OperacionesCarteraController::class, 'topMarcas'])->name('operaciones-cartera.top-marcas');

    Route::get('/ventas', [VentasController::class, 'index'])->name('ventas.index');
    Route::get('/ventas/data', [VentasController::class, 'data'])->name('ventas.data');
    Route::get('/ventas/top-marcas', [VentasController::class, 'topMarcas'])->name('ventas.top-marcas');
    Route::get('/ventas/autorematados', [VentasController::class, 'autorematados'])->name('ventas.autorematados');

    Route::get('/inventario-piso', [InventarioPisoController::class, 'index'])->name('inventario-piso.index');
    Route::get('/inventario-piso/data', [InventarioPisoController::class, 'data'])->name('inventario-piso.data');
    Route::get('/inventario-piso/top-marcas', [InventarioPisoController::class, 'topMarcas'])->name('inventario-piso.top-marcas');
    Route::get('/inventario-piso/autovaluados', [InventarioPisoController::class, 'autovaluados'])->name('inventario-piso.autovaluados');

    Route::get('/inventario-apartados', [InventarioApartadosController::class, 'index'])->name('inventario-apartados.index');
    Route::get('/inventario-apartados/data', [InventarioApartadosController::class, 'data'])->name('inventario-apartados.data');
    Route::get('/inventario-apartados/top-marcas', [InventarioApartadosController::class, 'topMarcas'])->name('inventario-apartados.top-marcas');

    Route::get('/inventario-rematado', [InventarioRematadoController::class, 'index'])->name('inventario-rematado.index');
    Route::get('/inventario-rematado/data', [InventarioRematadoController::class, 'data'])->name('inventario-rematado.data');

    // Módulo de Caminado (Auditoría, Revisión y Monitoreo)
    Route::get('/caminado', [CaminadoController::class, 'index'])->name('caminado.index');
    Route::get('/caminado/data', [CaminadoController::class, 'data'])->name('caminado.data');
    Route::get('/caminado/articulos', [CaminadoController::class, 'getArticulos'])->name('caminado.articulos');
    Route::post('/caminado/guardar', [CaminadoController::class, 'store'])->name('caminado.store');
    Route::get('/caminado/historial', [CaminadoController::class, 'historial'])->name('caminado.historial');
    Route::get('/caminado/historial/{id}', [CaminadoController::class, 'show'])->name('caminado.historial.show');
    Route::delete('/caminado/historial/{id}', [CaminadoController::class, 'destroy'])->name('caminado.historial.destroy');
    Route::get('/caminado/cargar/{id}', [CaminadoController::class, 'cargar'])->name('caminado.cargar');
    Route::get('/caminado/show/{id}', [CaminadoController::class, 'show'])->name('caminado.show');
    Route::delete('/caminado/{id}', [CaminadoController::class, 'destroy'])->name('caminado.destroy');
    Route::get('/caminado/csv/{id}', [CaminadoController::class, 'exportarCsv'])->name('caminado.csv');
    Route::get('/caminado/exportar/{id}', [CaminadoController::class, 'exportarCsv'])->name('caminado.exportar');

    Route::get('/inventario-credito', function () {
        return redirect()->route('creditos.index', ['tab' => 'inventario']);
    })->name('inventario-credito.index');
    Route::get('/inventario-credito/data', [InventarioCreditoController::class, 'data'])->name('inventario-credito.data');
    Route::get('/inventario-credito/top-marcas', [InventarioCreditoController::class, 'topMarcas'])->name('inventario-credito.top-marcas');

    Route::get('/clientes', [ClientesController::class, 'index'])->name('clientes.index');
    Route::get('/clientes/data', [ClientesController::class, 'data'])->name('clientes.data');

    Route::get('/creditos', [CreditosController::class, 'index'])->name('creditos.index');
    Route::get('/creditos/data', [CreditosController::class, 'data'])->name('creditos.data');

    Route::get('/certificados', [CertificadosController::class, 'index'])->name('certificados.index');
    Route::get('/certificados/data', [CertificadosController::class, 'data'])->name('certificados.data');

    Route::get('/gastos-finanzas', [GastosFinanzasController::class, 'index'])->name('gastos-finanzas.index');
    Route::get('/gastos-finanzas/data', [GastosFinanzasController::class, 'data'])->name('gastos-finanzas.data');

    Route::get('/bancos', [BancosController::class, 'index'])->name('bancos.index');
    Route::get('/bancos/data', [BancosController::class, 'data'])->name('bancos.data');

    Route::get('/colaboradores', [ColaboradoresController::class, 'index'])->name('colaboradores.index');
    Route::get('/colaboradores/data', [ColaboradoresController::class, 'data'])->name('colaboradores.data');

    Route::get('/metas-forecast', [MetasForecastController::class, 'index'])->name('metas-forecast.index');
    Route::get('/metas-forecast/data', [MetasForecastController::class, 'data'])->name('metas-forecast.data');

    Route::get('/tablero-control', [TableroControlController::class, 'index'])->name('tablero-control.index');
    Route::get('/tablero-control/data', [TableroControlController::class, 'data'])->name('tablero-control.data');

    Route::get('/graficas', [GraficasController::class, 'index'])->name('graficas.index');

    Route::get('/reporte-pagos-tarjeta', [ReportePagosTarjetaController::class, 'index'])->name('reporte-pagos-tarjeta.index');
    Route::get('/reporte-pagos-tarjeta/data', [ReportePagosTarjetaController::class, 'data'])->name('reporte-pagos-tarjeta.data');

    Route::get('/control-caja-arqueos', [ControlCajaArqueosController::class, 'index'])->name('control-caja-arqueos.index');
    Route::get('/control-caja-arqueos/data', [ControlCajaArqueosController::class, 'data'])->name('control-caja-arqueos.data');

    Route::get('/bonos-comisiones', [BonosComisionesController::class, 'index'])->name('bonos-comisiones.index');
    Route::get('/bonos-comisiones/data', [BonosComisionesController::class, 'data'])->name('bonos-comisiones.data');

    // Módulo Crédito Externo (Atrato)
    Route::get('/credito-externo', [CreditoExternoController::class, 'index'])->name('credito-externo.index');
    Route::get('/credito-externo/data', [CreditoExternoController::class, 'data'])->name('credito-externo.data');
    Route::get('/credito-externo/evidencia/{id}', [CreditoExternoController::class, 'evidencia'])->name('credito-externo.evidencia');

    // Módulo Tarjetas de Lealtad
    Route::get('/tarjetas-lealtad', [TarjetasLealtadController::class, 'index'])->name('tarjetas-lealtad.index');
    Route::get('/tarjetas-lealtad/data', [TarjetasLealtadController::class, 'data'])->name('tarjetas-lealtad.data');
    Route::get('/tarjetas-lealtad/cliente/{id}', [TarjetasLealtadController::class, 'clienteHistorial'])->name('tarjetas-lealtad.cliente');

    // Módulo Piloto MySonda (Fase 1 - Separado de SVM)
    Route::get('/mysonda/resumen-operaciones', [MysondaController::class, 'index'])->name('mysonda.index');
    Route::get('/mysonda/resumen-operaciones/data', [MysondaController::class, 'data'])->name('mysonda.data');
    Route::get('/mysonda/depositaria/data', [MysondaController::class, 'depositaria'])->name('mysonda.depositaria');
    Route::get('/mysonda/vitrina/data', [MysondaController::class, 'vitrina'])->name('mysonda.vitrina');
});

require __DIR__ . '/auth.php';