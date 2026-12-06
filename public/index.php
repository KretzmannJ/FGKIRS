<?php
/**
 * FGKIRS - Front Controller
 * Single entry point for all requests
 */

// Production: errors go to the log, never to the page (stack traces leak SQL and server paths)
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Start session
session_start();

// Load configuration and autoloader
require_once __DIR__ . '/../config/config.php';

// Import Router
use Core\Router;

// Create router instance
$router = new Router();

// =====================================================
// PUBLIC ROUTES
// =====================================================

// Temporary Sync Route (Remove after fixing)
$router->add('GET', '/debug-sync', function () {
    $path = __DIR__ . '/../app/Views/home';
    if (!is_dir($path))
        mkdir($path, 0755, true);

    $html = <<<'HTML'
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FGKIRS - Federação Gaúcha de Karatê</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50">
    <header class="bg-slate-900 text-white">
        <div class="container mx-auto px-4 py-6">
            <div class="flex justify-between items-center">
                <img src="/assets/images/logo-fgkirs.png" alt="FGKIRS" class="h-12">
                <a href="/login" class="bg-rose-600 hover:bg-rose-700 text-white font-semibold py-2 px-6 rounded-lg transition">
                    Área Administrativa
                </a>
            </div>
        </div>
    </header>
    <section class="bg-gradient-to-br from-rose-600 to-rose-800 text-white py-20">
        <div class="container mx-auto px-4 text-center">
            <h2 class="text-5xl font-bold mb-4">Bem-vindo ao FGKIRS</h2>
            <p class="text-xl mb-8">Sistema de Gerenciamento da Federação Gaúcha de Karatê</p>
            <div class="flex flex-col sm:flex-row gap-4 justify-center">
                <a href="/login" class="bg-white text-rose-600 hover:bg-gray-100 font-semibold py-3 px-8 rounded-lg transition">Acessar Sistema</a>
                <a href="#sobre" class="bg-transparent border-2 border-white hover:bg-white hover:text-rose-600 font-semibold py-3 px-8 rounded-lg transition">Saiba Mais</a>
            </div>
        </div>
    </section>
    <section id="sobre" class="py-16">
        <div class="container mx-auto px-4">
            <div class="max-w-4xl mx-auto">
                <h2 class="text-4xl font-bold text-slate-900 text-center mb-8">Sobre o Sistema</h2>
                <div class="grid md:grid-cols-2 gap-8 mb-12">
                    <div class="bg-white rounded-lg shadow-lg p-6">
                        <div class="w-16 h-16 bg-red-100 rounded-full flex items-center justify-center mb-4">
                            <svg class="w-8 h-8 text-red-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                        </div>
                        <h3 class="text-xl font-bold text-slate-900 mb-2">Gestão de Dojos</h3>
                        <p class="text-gray-600">Cadastro e gerenciamento completo de dojos afiliados à federação.</p>
                    </div>
                    <div class="bg-white rounded-lg shadow-lg p-6">
                        <div class="w-16 h-16 bg-slate-900 text-white rounded-full flex items-center justify-center mb-4">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                        </div>
                        <h3 class="text-xl font-bold text-slate-900 mb-2">Atletas</h3>
                        <p class="text-gray-600">Gerenciamento de alunos, senseis e colaboradores.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <footer class="bg-slate-900 text-white py-8">
        <div class="container mx-auto px-4 text-center">
            <p>&copy; FGKIRS - Federação Gaúcha de Karatê Interestilos.</p>
        </div>
    </footer>
</body>
</html>
HTML;

    file_put_contents(__DIR__ . '/../app/Views/home/index.php', $html);
    echo "<h1>Homepage Sincronizada!</h1><p>O conteúdo real foi injetado. Acesse a Home agora.</p>";
});

$router->add('GET', '/', 'HomeController@index');
$router->add('GET', '/home', 'HomeController@index');
$router->add('GET', '/quem-somos', 'HomeController@about');
$router->add('GET', '/a-fgkirs', function () {
    header('Location: /quem-somos', true, 301);
    exit;
});
$router->add('GET', '/regras-de-arbitragem', 'HomeController@arbitrationRules');
$router->add('GET', '/tabela-de-custas', 'HomeController@feeSchedule');
$router->add('GET', '/dojos', 'HomeController@dojos');
$router->add('GET', '/contato', 'HomeController@contact');
$router->add('POST', '/contato/enviar', 'HomeController@sendContact');

$router->add('GET', '/noticias', 'HomeController@newsIndex');
$router->add('GET', '/noticias/load', 'HomeController@newsLoadMore');
$router->add('GET', '/noticia/{slug}', 'HomeController@showNews');

$router->add('GET', '/eventos', 'HomeController@eventsIndex');
$router->add('GET', '/eventos/load', 'HomeController@eventsLoadMore');
$router->add('GET', '/evento/{slug}', 'HomeController@showEvent');

$router->add('GET', '/galerias', 'HomeController@galleriesIndex');
$router->add('GET', '/galeria/baixar/{id}', 'HomeController@downloadGalleryImage');
$router->add('GET', '/galeria/{slug}', 'HomeController@showGallery');

// =====================================================
// AUTHENTICATION ROUTES
// =====================================================

$router->add('GET', '/login', 'Auth\LoginController@showLoginForm');
$router->add('POST', '/login', 'Auth\LoginController@login');
$router->add('GET', '/logout', 'Auth\LoginController@logout');
$router->add('GET', '/recuperar-senha', 'Auth\LoginController@showForgotPasswordForm');
$router->add('POST', '/recuperar-senha', 'Auth\LoginController@sendResetLink');
$router->add('GET', '/redefinir-senha', 'Auth\LoginController@showResetPasswordForm');
$router->add('POST', '/redefinir-senha', 'Auth\LoginController@resetPassword');

// =====================================================
// ADMIN DASHBOARD ROUTES
// =====================================================

$router->add('GET', '/fgkirs-admin', 'Admin\DashboardController@index');
$router->add('GET', '/fgkirs-admin/dashboard/president', 'Admin\DashboardController@president');
$router->add('GET', '/fgkirs-admin/dashboard/sensei', 'Admin\DashboardController@sensei');

// =====================================================
// ADMIN - USERS
// =====================================================

$router->add('GET', '/fgkirs-admin/users', 'Admin\UserController@index');
$router->add('GET', '/fgkirs-admin/users/create', 'Admin\UserController@create');
$router->add('POST', '/fgkirs-admin/users/store', 'Admin\UserController@store');
$router->add('GET', '/fgkirs-admin/users/edit/{id}', 'Admin\UserController@edit');
$router->add('POST', '/fgkirs-admin/users/update/{id}', 'Admin\UserController@update');
$router->add('GET', '/fgkirs-admin/users/delete/{id}', 'Admin\UserController@delete');
$router->add('POST', '/fgkirs-admin/users/toggle-status/{id}', 'Admin\UserController@toggleStatus');
$router->add('GET', '/fgkirs-admin/users/profile/{id}', 'Admin\UserController@profile');

// =====================================================
// ADMIN - DOJOS
// =====================================================

$router->add('GET', '/fgkirs-admin/dojos', 'Admin\DojoController@index');
$router->add('GET', '/fgkirs-admin/dojos/create', 'Admin\DojoController@create');
$router->add('POST', '/fgkirs-admin/dojos/store', 'Admin\DojoController@store');
$router->add('GET', '/fgkirs-admin/dojos/edit/{id}', 'Admin\DojoController@edit');
$router->add('POST', '/fgkirs-admin/dojos/update/{id}', 'Admin\DojoController@update');
$router->add('GET', '/fgkirs-admin/dojos/delete/{id}', 'Admin\DojoController@delete');

// =====================================================
// ADMIN - STYLES
// =====================================================

$router->add('GET', '/fgkirs-admin/styles', 'Admin\StyleController@index');
$router->add('GET', '/fgkirs-admin/styles/create', 'Admin\StyleController@create');
$router->add('POST', '/fgkirs-admin/styles/store', 'Admin\StyleController@store');
$router->add('GET', '/fgkirs-admin/styles/edit/{id}', 'Admin\StyleController@edit');
$router->add('POST', '/fgkirs-admin/styles/update/{id}', 'Admin\StyleController@update');
$router->add('GET', '/fgkirs-admin/styles/delete/{id}', 'Admin\StyleController@delete');

// =====================================================
// ADMIN - GRADUATIONS
// =====================================================

$router->add('GET', '/fgkirs-admin/graduations', 'Admin\GraduationController@index');
$router->add('GET', '/fgkirs-admin/graduations/create', 'Admin\GraduationController@create');
$router->add('POST', '/fgkirs-admin/graduations/store', 'Admin\GraduationController@store');
$router->add('GET', '/fgkirs-admin/graduations/edit/{id}', 'Admin\GraduationController@edit');
$router->add('POST', '/fgkirs-admin/graduations/update/{id}', 'Admin\GraduationController@update');
$router->add('GET', '/fgkirs-admin/graduations/delete/{id}', 'Admin\GraduationController@delete');
$router->add('GET', '/fgkirs-admin/graduations/history/{id}', 'Admin\GraduationController@history');
$router->add('GET', '/fgkirs-admin/graduations/promote/{id}', 'Admin\GraduationController@promoteForm');
$router->add('POST', '/fgkirs-admin/graduations/promote', 'Admin\GraduationController@promoteStudent');

// Eventos: abas do dojo (atletas, equipes, árbitros, inscritos) e consolidado do Presidente
$router->add('GET', '/fgkirs-admin/championships/{id}/athletes', 'Admin\RegistrationController@athletes');
$router->add('GET', '/fgkirs-admin/championships/{id}/teams', 'Admin\RegistrationController@teams');
$router->add('GET', '/fgkirs-admin/championships/{id}/referees', 'Admin\RegistrationController@referees');
$router->add('GET', '/fgkirs-admin/championships/{id}/referees/search', 'Admin\RegistrationController@searchReferees');
$router->add('POST', '/fgkirs-admin/championships/{id}/referees/store', 'Admin\RegistrationController@storeReferee');
$router->add('GET', '/fgkirs-admin/championships/{id}/referees/delete/{refereeId}', 'Admin\RegistrationController@deleteReferee');
$router->add('GET', '/fgkirs-admin/championships/{id}/summary', 'Admin\RegistrationController@summary');
$router->add('GET', '/fgkirs-admin/championships/{id}/summary/print', 'Admin\RegistrationController@summaryPrint');
$router->add('GET', '/fgkirs-admin/championships/{id}/registrations', 'Admin\RegistrationPanelController@index');
$router->add('GET', '/fgkirs-admin/championships/{id}/registrations/print', 'Admin\RegistrationPanelController@printSheet');

// Categorias do evento, grade de inscrição, equipes e painel
$router->add('GET', '/fgkirs-admin/championships/{id}/categories', 'Admin\ChampionshipCategoryController@index');
$router->add('GET', '/fgkirs-admin/championships/{id}/categories/preview', 'Admin\ChampionshipCategoryController@preview');
$router->add('POST', '/fgkirs-admin/championships/{id}/categories/store', 'Admin\ChampionshipCategoryController@store');
$router->add('POST', '/fgkirs-admin/championships/{id}/categories/merge', 'Admin\ChampionshipCategoryController@merge');
$router->add('POST', '/fgkirs-admin/championships/{id}/categories/{categoryId}/status', 'Admin\ChampionshipCategoryController@status');
// Chaves, resultados e ranking
$router->add('GET', '/fgkirs-admin/championships/{id}/brackets', 'Admin\BracketController@index');
$router->add('POST', '/fgkirs-admin/championships/{id}/brackets/generate-all', 'Admin\BracketController@generateAll');
$router->add('GET', '/fgkirs-admin/championships/{id}/brackets/print', 'Admin\BracketController@printAll');
$router->add('GET', '/fgkirs-admin/championships/{id}/brackets/{categoryId}', 'Admin\BracketController@show');
$router->add('GET', '/fgkirs-admin/championships/{id}/brackets/{categoryId}/data', 'Admin\BracketController@data');
$router->add('POST', '/fgkirs-admin/championships/{id}/brackets/{categoryId}/generate', 'Admin\BracketController@generate');
$router->add('POST', '/fgkirs-admin/championships/{id}/brackets/{categoryId}/swap', 'Admin\BracketController@swap');
$router->add('POST', '/fgkirs-admin/championships/{id}/brackets/{categoryId}/winner', 'Admin\BracketController@winner');
$router->add('POST', '/fgkirs-admin/championships/{id}/brackets/{categoryId}/clear-winner', 'Admin\BracketController@clearWinner');
$router->add('POST', '/fgkirs-admin/championships/{id}/brackets/{categoryId}/clear-results', 'Admin\BracketController@clearResults');
$router->add('POST', '/fgkirs-admin/championships/{id}/brackets/{categoryId}/sync', 'Admin\BracketController@sync');
$router->add('POST', '/fgkirs-admin/championships/{id}/brackets/{categoryId}/delete', 'Admin\BracketController@delete');
$router->add('POST', '/fgkirs-admin/championships/{id}/brackets/{categoryId}/move', 'Admin\BracketController@move');
$router->add('GET', '/fgkirs-admin/championships/{id}/results', 'Admin\BracketController@results');
$router->add('GET', '/fgkirs-admin/ranking', 'Admin\RankingController@index');
$router->add('GET', '/fgkirs-admin/championships/{id}/grid', 'Admin\RegistrationController@grid');
$router->add('GET', '/fgkirs-admin/championships/{id}/grid/suggest', 'Admin\RegistrationController@suggest');
$router->add('POST', '/fgkirs-admin/championships/{id}/grid/save', 'Admin\RegistrationController@save');
$router->add('POST', '/fgkirs-admin/championships/{id}/grid/submit', 'Admin\RegistrationController@submit');
$router->add('POST', '/fgkirs-admin/championships/{id}/registrations/confirm', 'Admin\RegistrationPanelController@confirm');
$router->add('GET', '/fgkirs-admin/championships/{id}/registrations/export', 'Admin\RegistrationPanelController@export');
$router->add('POST', '/fgkirs-admin/championships/{id}/registrations/{registrationId}/cancel', 'Admin\RegistrationController@cancel');
$router->add('POST', '/fgkirs-admin/championships/{id}/registrations/{registrationId}/override', 'Admin\RegistrationPanelController@override');
$router->add('GET', '/fgkirs-admin/championships/{id}/registrations/{registrationId}/log', 'Admin\RegistrationPanelController@log');
$router->add('POST', '/fgkirs-admin/championships/{id}/teams/create', 'Admin\RegistrationController@storeTeam');
$router->add('POST', '/fgkirs-admin/championships/{id}/teams/{teamId}/cancel', 'Admin\RegistrationController@cancelTeam');

// Regulamentos (divisões e gerador de categorias — só admin)
$router->add('GET', '/fgkirs-admin/rulesets', 'Admin\RulesetController@index');
$router->add('GET', '/fgkirs-admin/rulesets/create', 'Admin\RulesetController@create');
$router->add('POST', '/fgkirs-admin/rulesets/store', 'Admin\RulesetController@store');
$router->add('GET', '/fgkirs-admin/rulesets/edit/{id}', 'Admin\RulesetController@edit');
$router->add('POST', '/fgkirs-admin/rulesets/update/{id}', 'Admin\RulesetController@update');
$router->add('POST', '/fgkirs-admin/rulesets/duplicate/{id}', 'Admin\RulesetController@duplicate');
$router->add('GET', '/fgkirs-admin/rulesets/{id}/preview', 'Admin\RulesetController@preview');
$router->add('POST', '/fgkirs-admin/rulesets/{id}/ages', 'Admin\RulesetController@saveAges');
$router->add('POST', '/fgkirs-admin/rulesets/{id}/belts', 'Admin\RulesetController@saveBelts');
$router->add('POST', '/fgkirs-admin/rulesets/{id}/weights', 'Admin\RulesetController@saveWeights');
$router->add('POST', '/fgkirs-admin/rulesets/{id}/disciplines', 'Admin\RulesetController@saveDisciplines');

// Atletas (cadastro permanente do dojo)
$router->add('GET', '/fgkirs-admin/athletes', 'Admin\AthleteController@index');
$router->add('GET', '/fgkirs-admin/athletes/create', 'Admin\AthleteController@create');
$router->add('POST', '/fgkirs-admin/athletes/store', 'Admin\AthleteController@store');
$router->add('GET', '/fgkirs-admin/athletes/edit/{id}', 'Admin\AthleteController@edit');
$router->add('POST', '/fgkirs-admin/athletes/update/{id}', 'Admin\AthleteController@update');
$router->add('POST', '/fgkirs-admin/athletes/toggle-status/{id}', 'Admin\AthleteController@toggleStatus');
$router->add('GET', '/fgkirs-admin/athletes/fragment/new', 'Admin\AthleteController@fragmentForm');
$router->add('GET', '/fgkirs-admin/athletes/fragment/edit/{id}', 'Admin\AthleteController@fragmentForm');
$router->add('GET', '/fgkirs-admin/athletes/fragment/view/{id}', 'Admin\AthleteController@fragmentView');

// Certificado de graduação (emitido a partir da lista de atletas)
$router->add('GET', '/fgkirs-admin/athletes/certificate-draft/{id}', 'Admin\CertificateController@draft');
$router->add('POST', '/fgkirs-admin/athletes/certificate-store/{id}', 'Admin\CertificateController@store');
$router->add('GET', '/fgkirs-admin/certificates/{id}', 'Admin\CertificateController@show');
$router->add('POST', '/fgkirs-admin/certificates/delete/{id}', 'Admin\CertificateController@delete');

// Finance: dojo ledger with the federation (sensei: own dojo; admin: every dojo)
$router->add('GET', '/fgkirs-admin/finance', 'Admin\FinanceController@index');
$router->add('GET', '/fgkirs-admin/finance/pix', 'Admin\FinanceController@pix');
$router->add('POST', '/fgkirs-admin/finance/payments', 'Admin\FinanceController@submit');
$router->add('GET', '/fgkirs-admin/finance/payments/{id}', 'Admin\FinanceController@payment');
$router->add('GET', '/fgkirs-admin/finance/payments/{id}/receipt', 'Admin\FinanceController@receipt');
$router->add('POST', '/fgkirs-admin/finance/payments/{id}/confirm', 'Admin\FinanceController@confirm');
$router->add('POST', '/fgkirs-admin/finance/payments/{id}/reject', 'Admin\FinanceController@reject');
$router->add('POST', '/fgkirs-admin/finance/charges/{id}/cancel', 'Admin\FinanceController@cancelCharge');
$router->add('GET', '/fgkirs-admin/finance/annual', 'Admin\FinanceController@annual');
$router->add('POST', '/fgkirs-admin/finance/annual', 'Admin\FinanceController@launchAnnual');
$router->add('GET', '/fgkirs-admin/finance/settings', 'Admin\FinanceController@settings');
$router->add('POST', '/fgkirs-admin/finance/settings', 'Admin\FinanceController@saveSettings');

// =====================================================
// ADMIN - POSTS/NEWS
// =====================================================

$router->add('GET', '/fgkirs-admin/posts', 'Admin\PostController@index');
$router->add('GET', '/fgkirs-admin/posts/create', 'Admin\PostController@create');
$router->add('POST', '/fgkirs-admin/posts/store', 'Admin\PostController@store');
$router->add('GET', '/fgkirs-admin/posts/edit/{id}', 'Admin\PostController@edit');
$router->add('POST', '/fgkirs-admin/posts/update/{id}', 'Admin\PostController@update');
$router->add('GET', '/fgkirs-admin/posts/delete/{id}', 'Admin\PostController@delete');
$router->add('POST', '/fgkirs-admin/posts/add-image/{id}', 'Admin\PostController@addImage');
$router->add('GET', '/fgkirs-admin/posts/remove-image/{id}', 'Admin\PostController@removeImage');
$router->add('GET', '/fgkirs-admin/posts/set-featured/{id}', 'Admin\PostController@setFeatured');

// =====================================================
// ADMIN - GALLERIES
// =====================================================

$router->add('GET', '/fgkirs-admin/galleries', 'Admin\GalleryController@index');
$router->add('GET', '/fgkirs-admin/galleries/create', 'Admin\GalleryController@create');
$router->add('POST', '/fgkirs-admin/galleries/store', 'Admin\GalleryController@store');
$router->add('GET', '/fgkirs-admin/galleries/edit/{id}', 'Admin\GalleryController@edit');
$router->add('POST', '/fgkirs-admin/galleries/update/{id}', 'Admin\GalleryController@update');
$router->add('GET', '/fgkirs-admin/galleries/delete/{id}', 'Admin\GalleryController@delete');
$router->add('POST', '/fgkirs-admin/galleries/upload-zip/{id}', 'Admin\GalleryController@uploadZip');
$router->add('POST', '/fgkirs-admin/galleries/upload-zip-extract/{id}', 'Admin\GalleryController@uploadZipExtract');
$router->add('POST', '/fgkirs-admin/galleries/process-batch/{id}', 'Admin\GalleryController@processBatch');
$router->add('POST', '/fgkirs-admin/galleries/upload-images/{id}', 'Admin\GalleryController@uploadImages');
$router->add('GET', '/fgkirs-admin/galleries/remove-image/{id}', 'Admin\GalleryController@removeImage');
$router->add('GET', '/fgkirs-admin/galleries/set-cover/{id}', 'Admin\GalleryController@setCover');

// =====================================================
// ADMIN - FEDERATION PROFILE
// =====================================================

$router->add('GET', '/fgkirs-admin/federation-profile', 'Admin\FederationProfileController@edit');
$router->add('POST', '/fgkirs-admin/federation-profile/update', 'Admin\FederationProfileController@update');

// =====================================================
// ADMIN - POPUP
// =====================================================

$router->add('GET', '/fgkirs-admin/popup', 'Admin\PopupController@edit');
$router->add('POST', '/fgkirs-admin/popup/update', 'Admin\PopupController@update');
$router->add('GET', '/fgkirs-admin/popup/remove-image', 'Admin\PopupController@removeImage');

// =====================================================
// ADMIN - FEE SCHEDULE (president only)
// =====================================================

$router->add('GET', '/fgkirs-admin/fees', 'Admin\FeeScheduleController@edit');
$router->add('POST', '/fgkirs-admin/fees/update', 'Admin\FeeScheduleController@update');

// =====================================================
// ADMIN - COMPETITION CATEGORIES
// =====================================================


// =====================================================
// ADMIN - CHAMPIONSHIPS (Eventos de disputa)
// =====================================================

$router->add('GET', '/fgkirs-admin/championships', 'Admin\ChampionshipController@index');
$router->add('GET', '/fgkirs-admin/championships/create', 'Admin\ChampionshipController@create');
$router->add('POST', '/fgkirs-admin/championships/store', 'Admin\ChampionshipController@store');
$router->add('GET', '/fgkirs-admin/championships/edit/{id}', 'Admin\ChampionshipController@edit');
$router->add('POST', '/fgkirs-admin/championships/update/{id}', 'Admin\ChampionshipController@update');
$router->add('GET', '/fgkirs-admin/championships/delete/{id}', 'Admin\ChampionshipController@delete');

// Abas de inscricao (sensei do dojo e presidente)





// =====================================================
// ADMIN - BOARD (Estrutura Administrativa)
// =====================================================

$router->add('GET', '/fgkirs-admin/board', 'Admin\BoardController@index');
$router->add('POST', '/fgkirs-admin/board/save', 'Admin\BoardController@save');

// =====================================================
// ADMIN - HELP (Ajuda)
// =====================================================

$router->add('GET', '/fgkirs-admin/help', 'Admin\HelpController@index');
$router->add('POST', '/fgkirs-admin/help/store', 'Admin\HelpController@store');
$router->add('GET', '/fgkirs-admin/help/delete/{id}', 'Admin\HelpController@delete');

// =====================================================
// DISPATCH ROUTER
// =====================================================

$router->dispatch();
