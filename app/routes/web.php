<?php

use App\Services\Security;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{PublicCaptureController, SuperAdminController};
use App\Http\Middleware\SuperAdminAuth;

// Painel super admin e formulários públicos usam sessão em ficheiro (independente do ERP, que usa tokens).
if (request()->is('superadmin', 'superadmin/*', 'feedback', 'contacto')) {
    config(['session.driver' => 'file', 'session.cookie' => 'marksuite_sa', 'session.http_only' => true, 'session.same_site' => 'strict',
        'session.secure' => request()->isSecure(), 'session.lifetime' => 120]);
}

// Descadastro da Prospecção IA: link assinado enviado no email (sem login).
Route::get('/prospect/optout/{tenant}/{id}', [\App\Http\Controllers\Api\ProspectController::class, 'publicOptout'])
    ->middleware(['signed', 'throttle:20,1'])->whereNumber(['tenant', 'id'])->name('prospect.optout');

// ---------- formulários públicos (captura de leads e feedback) ----------
Route::get('/contacto', [PublicCaptureController::class, 'leadForm']);
Route::post('/contacto', [PublicCaptureController::class, 'lead'])->middleware('throttle:10,60');
Route::get('/feedback', [PublicCaptureController::class, 'feedbackForm']);
Route::post('/feedback', [PublicCaptureController::class, 'feedback'])->middleware('throttle:10,60');

// ---------- super admin ----------
Route::prefix('superadmin')->group(function () {
    Route::get('/login', [SuperAdminController::class, 'loginForm'])->name('sa.login');
    Route::post('/login', [SuperAdminController::class, 'login'])->middleware('throttle:10,15');
    Route::middleware(SuperAdminAuth::class)->group(function () {
        Route::get('/', [SuperAdminController::class, 'dashboard'])->name('sa.dashboard');
        Route::post('/logout', [SuperAdminController::class, 'logout']);
        Route::post('/password', [SuperAdminController::class, 'password']);
        Route::get('/empresas', [SuperAdminController::class, 'tenants'])->name('sa.tenants');
        Route::get('/empresas/{id}', [SuperAdminController::class, 'tenant'])->name('sa.tenant');
        Route::post('/empresas/{id}', [SuperAdminController::class, 'updateTenant']);
        Route::post('/empresas/{id}/excluir', [SuperAdminController::class, 'deleteTenant'])->whereNumber('id');
        Route::post('/empresas/{id}/modulos', [SuperAdminController::class, 'tenantModule']);
        Route::get('/home', [\App\Http\Controllers\HomeAdminController::class, 'index'])->name('sa.home');
        Route::post('/home/textos', [\App\Http\Controllers\HomeAdminController::class, 'saveTexts']);
        Route::post('/home/modulos', [\App\Http\Controllers\HomeAdminController::class, 'saveModules']);
        Route::post('/home/faq', [\App\Http\Controllers\HomeAdminController::class, 'saveFaq']);
        Route::get('/home/modulo/{key}', [\App\Http\Controllers\HomeAdminController::class, 'module'])->name('sa.home.module');
        Route::post('/home/modulo/{key}', [\App\Http\Controllers\HomeAdminController::class, 'saveModule']);
        Route::post('/home/modulo/{key}/repor', [\App\Http\Controllers\HomeAdminController::class, 'resetModule']);
        Route::post('/home/imagem/{module}', [\App\Http\Controllers\HomeAdminController::class, 'upload']);
        Route::post('/home/imagem/{id}/apagar', [\App\Http\Controllers\HomeAdminController::class, 'deleteImage'])->whereNumber('id');
        Route::get('/precos', [SuperAdminController::class, 'prices'])->name('sa.prices');
        Route::post('/precos', [SuperAdminController::class, 'savePrices']);
        Route::get('/encomendas', [SuperAdminController::class, 'orders'])->name('sa.orders');
        Route::get('/encomendas/{id}', [SuperAdminController::class, 'order'])->name('sa.order');
        Route::get('/encomendas/{id}/comprovativo', [SuperAdminController::class, 'proofFile']);
        Route::get('/encomendas/{id}/fatura', [SuperAdminController::class, 'invoice']);
        Route::post('/encomendas/{id}', [SuperAdminController::class, 'orderAction']);
        Route::get('/utilizadores', [SuperAdminController::class, 'users'])->name('sa.users');
        Route::post('/utilizadores/{id}', [SuperAdminController::class, 'userAction']);
        Route::get('/leads', [SuperAdminController::class, 'leads'])->name('sa.leads');
        Route::post('/leads/{id}', [SuperAdminController::class, 'updateLead']);
        Route::get('/feedbacks', [SuperAdminController::class, 'feedbacks'])->name('sa.feedbacks');
        Route::post('/feedbacks/{id}', [SuperAdminController::class, 'updateFeedback']);
        Route::get('/seguranca', [SuperAdminController::class, 'security'])->name('sa.security');
        Route::post('/seguranca/desbloquear', [SuperAdminController::class, 'unban']);
    });
});

// ---------- landing page pública (vitrine dos módulos) ----------
Route::get('/home', [\App\Http\Controllers\LandingController::class, 'home']);
Route::get('/home/teste', [\App\Http\Controllers\LandingController::class, 'trial']);
Route::view('/home/termos', 'site.legal.termos');
Route::view('/home/privacidade', 'site.legal.privacidade');
Route::get('/home/checkout', [\App\Http\Controllers\LandingController::class, 'checkout']);
Route::get('/home/pagamento/{token}', [\App\Http\Controllers\LandingController::class, 'payment'])->where('token', '[a-f0-9]{48}');
Route::get('/home/pagamento/{token}/proforma', [\App\Http\Controllers\LandingController::class, 'proforma'])->where('token', '[a-f0-9]{48}');
Route::get('/home/{slug}', [\App\Http\Controllers\LandingController::class, 'module'])->where('slug', '[a-z]+');
Route::get('/home-img/{id}', [\App\Http\Controllers\LandingController::class, 'image'])->whereNumber('id');
Route::get('/sitemap.xml', [\App\Http\Controllers\LandingController::class, 'sitemap']);

// O ERP (React) é servido a partir de public/app; "/" e qualquer rota fora de /api abrem a aplicação.
Route::get('/{any?}', function (Request $r) {
    // Honeypot: ninguém legítimo pede estes caminhos. Quem o faz é um scanner/atacante -> bloqueio automático.
    if (preg_match('~^(\.env|\.git|\.svn|\.aws|\.ssh|\.ht|wp-|xmlrpc|phpmyadmin|pma|myadmin|adminer|administrator|cgi-bin|vendor/|storage/|backup|dump\.sql|database\.sqlite|config\.php|phpinfo|info\.php|shell|eval-stdin|actuator|server-status|boaform|hnap1|console|telescope|horizon)~i', ltrim($r->path(), '/'))) {
        if ($ip = $r->ip()) {
            Security::event('HONEYPOT', $ip, null, 'GET /' . substr($r->path(), 0, 120));
            Security::ban($ip, 'Scanner: pedido a /' . substr($r->path(), 0, 60), 1440);
        }
        return response('Not found', 404);
    }
    $index = public_path('app/index.html');
    abort_unless(is_file($index), 503, 'Frontend não compilado. Execute: cd frontend && npm install && npm run build');
    return response()->file($index, ['Content-Type' => 'text/html; charset=utf-8']);
})->where('any', '^(?!api|up|app/|superadmin|contacto|feedback|home|sitemap).*$');
