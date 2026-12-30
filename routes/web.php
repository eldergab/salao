<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\PlatformController;
use App\Http\Controllers\PublicSalonController;
Route::view('/','welcome')->name('home');

Route::get('/saloes', [PublicSalonController::class, 'index'])
    ->name('public.salons.index');

Route::get('/saloes/{slug}', [PublicSalonController::class, 'show'])
    ->name('public.salons.show');

Route::middleware('guest')->group(function(){Route::get('/entrar',[AuthController::class,'form'])->name('login');Route::post('/entrar',[AuthController::class,'login'])->middleware('throttle:10,1');Route::get('/cadastro',[AuthController::class,'registerForm'])->name('register');Route::post('/cadastro',[AuthController::class,'register'])->middleware('throttle:5,1');});
Route::post('/sair',[AuthController::class,'logout'])->middleware('auth')->name('logout');
Route::middleware(['auth','salon'])->prefix('painel')->name('panel.')->group(function(){
 Route::get('/',[PanelController::class,'dashboard'])->name('dashboard');
 foreach(['profissionais'=>'professionals','servicos'=>'services','clientes'=>'clients','produtos'=>'products'] as $uri=>$method){Route::get('/'.$uri,[PanelController::class,$method])->name($uri.'.index');Route::post('/'.$uri,[PanelController::class,$method])->name($uri.'.store');}
 Route::get('/agendamentos',[PanelController::class,'appointments'])->name('agendamentos.index');Route::post('/agendamentos',[PanelController::class,'appointments'])->name('agendamentos.store');
 Route::patch('/agendamentos/{appointment}/status',[PanelController::class,'appointmentStatus'])->name('appointments.status');
});
Route::middleware(['auth','platform'])->prefix('plataforma')->name('platform.')->group(function(){Route::get('/',[PlatformController::class,'index'])->name('dashboard');Route::get('/saloes',[PlatformController::class,'salons'])->name('salons');Route::patch('/saloes/{salon}',[PlatformController::class,'toggle'])->name('salons.toggle');});

// Módulo Financeiro — Bloco 1
Route::middleware(['auth', 'salon'])
    ->prefix('painel/financeiro')
    ->name('panel.finance.')
    ->controller(\App\Http\Controllers\FinanceController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/contas', 'storeAccount')->name('accounts.store');
        Route::post('/categorias', 'storeCategory')->name('categories.store');
        Route::post('/formas-pagamento', 'storePaymentMethod')->name('payment-methods.store');
        Route::post('/lancamentos', 'storeTransaction')->name('transactions.store');
        Route::post('/transferencias', 'storeTransfer')->name('transfers.store');
        Route::post('/transferencias/{transfer}/estornar', 'reverseTransfer')->name('transfers.reverse');
    });
