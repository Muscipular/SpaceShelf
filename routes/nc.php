<?php

use Illuminate\Support\Facades\Route;
use OGame\Http\Controllers\Nc\ApiController;
use OGame\Http\Controllers\Nc\AllianceController;
use OGame\Http\Controllers\Nc\CharacterClassController;
use OGame\Http\Controllers\Nc\PageController;
use OGame\Http\Controllers\Nc\PremiumController;
use OGame\Http\Controllers\Nc\FleetController;
use OGame\Http\Controllers\Nc\GalaxyController;
use OGame\Http\Controllers\Nc\MessagesController;
use OGame\Http\Controllers\Nc\HighscoreController;
use OGame\Http\Controllers\Nc\OptionsController;
use OGame\Http\Controllers\Nc\MerchantController;
use OGame\Http\Controllers\Nc\ChatController;
use OGame\Http\Controllers\Nc\CommunityController;
use OGame\Http\Controllers\Nc\SimulatorController;
use OGame\Http\Middleware\NcApi;

Route::prefix('nc')->name('nc.')->group(function () {
    Route::get('api/catalog', [ApiController::class, 'catalog'])
        ->middleware([NcApi::class, 'auth', 'banned'])->name('api.catalog');
    // 消息按账号读取，不依赖星球，也不通过 globalgame 触发游戏结算。
    Route::prefix('api/messages')->name('api.messages.')->middleware([NcApi::class, 'auth', 'banned'])->group(function () {
        Route::get('metadata', [MessagesController::class, 'metadata'])->name('metadata');
        Route::get('/', [MessagesController::class, 'index'])->name('index');
        Route::get('{message}', [MessagesController::class, 'show'])->whereNumber('message')->name('show');
        Route::post('actions', [MessagesController::class, 'action'])->name('action');
    });
    // 排行榜读取已生成的积分和历史，不经过星球结算中间件。
    Route::prefix('api/highscore')->name('api.highscore.')->middleware([NcApi::class, 'auth', 'banned'])->group(function () {
        Route::get('/', [HighscoreController::class, 'index'])->name('index');
        Route::get('timeline', [HighscoreController::class, 'timeline'])->name('timeline');
    });
    Route::prefix('api/options')->name('api.options.')->middleware([NcApi::class, 'auth', 'banned'])->group(function () {
        Route::get('/', [OptionsController::class, 'index'])->name('index');
        Route::post('preferences', [OptionsController::class, 'preferences'])->name('preferences');
        Route::post('username', [OptionsController::class, 'username'])->name('username');
        Route::post('password', [OptionsController::class, 'password'])->name('password');
        Route::post('vacation', [OptionsController::class, 'vacation'])->name('vacation');
    });
    Route::prefix('api')->name('api.')->middleware([NcApi::class, 'auth', 'banned'])->group(function () {
        Route::get('simulator', [SimulatorController::class, 'index'])->name('simulator');
        Route::get('simulator/reports/{message}', [SimulatorController::class, 'report'])->whereNumber('message')->name('simulator.report');
        Route::get('rewards', [CommunityController::class, 'rewards'])->name('rewards');
        Route::post('rewards/claim', [CommunityController::class, 'claim'])->name('rewards.claim');
        Route::get('shop', [CommunityController::class, 'shop'])->name('shop');
        Route::post('shop/buy', [CommunityController::class, 'buy'])->name('shop.buy');
        Route::get('buddies', [CommunityController::class, 'buddies'])->name('buddies');
        Route::post('buddies/viewed', [CommunityController::class, 'viewed'])->name('buddies.viewed');
        Route::post('buddies/action', [CommunityController::class, 'change'])->middleware('throttle:60,1')->name('buddies.action');
    });
    Route::prefix('api/chat')->name('api.chat.')->middleware([NcApi::class, 'auth', 'banned'])->group(function () {
        Route::get('summary', [ChatController::class, 'summary'])->name('summary');
        Route::get('contacts', [ChatController::class, 'contacts'])->name('contacts');
        Route::get('history', [ChatController::class, 'history'])->name('history');
        Route::post('send', [ChatController::class, 'send'])->middleware('throttle:chatsend')->name('send');
        Route::post('read', [ChatController::class, 'read'])->name('read');
    });
    Route::prefix('api/alliance')->name('api.alliance.')->middleware([NcApi::class, 'auth', 'banned'])->group(function () {
        Route::get('/', [AllianceController::class, 'index'])->name('index');
        Route::get('access', [AllianceController::class, 'access'])->name('access');
        Route::get('search', [AllianceController::class, 'search'])->name('search');
        Route::get('info/{id}', [AllianceController::class, 'info'])->whereNumber('id')->name('info');
        Route::post('action', [AllianceController::class, 'action'])->name('action');
        Route::post('class', [AllianceController::class, 'changeClass'])->name('class');
        Route::post('system', [AllianceController::class, 'system'])->name('system');
    });
    Route::prefix('api/characterclass')->name('api.characterclass.')->middleware([NcApi::class, 'auth', 'banned'])->group(function () {
        Route::get('/', [CharacterClassController::class, 'index'])->name('index');
        Route::post('select', [CharacterClassController::class, 'select'])->name('select');
        Route::post('deselect', [CharacterClassController::class, 'deselect'])->name('deselect');
    });
    Route::prefix('api/premium')->name('api.premium.')->middleware([NcApi::class, 'auth', 'banned'])->group(function () {
        Route::get('/', [PremiumController::class, 'index'])->name('index');
        Route::post('hire', [PremiumController::class, 'hire'])->name('hire');
    });
    Route::prefix('api/merchant')->name('api.merchant.')->middleware([NcApi::class, 'auth', 'banned'])->group(function () {
        Route::get('state', [MerchantController::class, 'state'])->name('state');
        Route::post('preview', [MerchantController::class, 'preview'])->name('preview');
        Route::post('actions/{action}', [MerchantController::class, 'action'])->whereIn('action', ['call', 'dismiss', 'trade', 'scrap-bargain', 'scrap-trade'])->name('action');
        Route::post('bids/{round}', [MerchantController::class, 'bid'])->whereNumber('round')->name('bid');
        Route::post('import/today', [MerchantController::class, 'today'])->name('today');
        Route::post('import/{offer}/{action}', [MerchantController::class, 'import'])->whereNumber('offer')->whereIn('action', ['buy', 'reroll', 'claim'])->name('import');
        Route::get('items/preview', [MerchantController::class, 'itemPreview'])->name('item-preview');
        Route::post('items/use', [MerchantController::class, 'useItem'])->name('item-use');
        Route::get('receipts/{kind}/{requestId}', [MerchantController::class, 'receipt'])->whereIn('kind', ['market', 'auction', 'import', 'item'])->whereUuid('requestId')->name('receipt');
    });
    Route::prefix('api')->name('api.')->middleware([NcApi::class, 'auth', 'banned', 'globalgame'])->group(function () {
        Route::get('galaxy', [GalaxyController::class, 'index'])->name('galaxy');
        Route::post('planet/{action}', [\OGame\Http\Controllers\Nc\PlanetController::class, 'action'])
            ->whereIn('action', ['rename', 'verify', 'abandon', 'reserve', 'cancel'])
            ->middleware('throttle:12,1')->name('planet.action');
        Route::get('fleet/movements', [FleetController::class, 'movements'])->name('fleet.movements');
        Route::get('fleet/dispatch', [FleetController::class, 'configuration'])->name('fleet.dispatch');
        Route::post('fleet/target', [FleetController::class, 'target'])->name('fleet.target');
        Route::post('fleet/preview', [FleetController::class, 'preview'])->name('fleet.preview');
        Route::post('fleet/send', [FleetController::class, 'send'])->name('fleet.send');
        Route::post('fleet/recall', [FleetController::class, 'recall'])->name('fleet.recall');
        Route::get('fleet/templates', [FleetController::class, 'templates'])->name('fleet.templates');
        Route::post('fleet/templates/save', [FleetController::class, 'saveTemplate'])->name('fleet.templates.save');
        Route::post('fleet/templates/delete', [FleetController::class, 'deleteTemplate'])->name('fleet.templates.delete');
        Route::post('fleet/quick-expedition/preview', [FleetController::class, 'quickPreview'])->name('fleet.quick.preview');
        Route::post('fleet/quick-expedition/send', [FleetController::class, 'quickSend'])->name('fleet.quick.send');
        Route::post('fleet/quick-expedition/receipt', [FleetController::class, 'quickReceipt'])->name('fleet.quick.receipt');
        Route::get('unit-properties', [ApiController::class, 'unitProperties'])->name('unit-properties');
        Route::get('state', [ApiController::class, 'state'])->name('state');
        Route::post('actions/{action}', [ApiController::class, 'action'])->name('action');
    });
    Route::any('api/{path?}', fn () => response()->json(['message' => __('nc.notFound')], 404))
        ->where('path', '.*')->middleware(NcApi::class);
    Route::get('legacy/{destination}', [PageController::class, 'legacy'])->name('legacy');
    Route::get('/{page?}', [PageController::class, 'index'])
        ->where('page', 'login|buildings|research|shipyard|defense|galaxy|messages|highscore|alliance|options|merchant|premium|characterclass|chat|rewards|shop|buddies|more|simulator|fleet|fleet/dispatch|fleet/templates')->name('index');
});
