<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use OGame\Models\BuildingQueue;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class NcClientTest extends IsolatedAccountTestCase
{
    private function stateUrl(int $planetId, string $page = 'overview'): string
    {
        return '/nc/api/state?' . http_build_query(['planet_id' => $planetId, 'page' => $page]);
    }

    /** @param array<string, mixed> $body */
    private function act(string $action, array $body): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/nc/api/actions/' . $action, $body + [
            'planet_id' => $this->planetService->getPlanetId(),
        ], ['X-CSRF-TOKEN' => csrf_token()]);
    }

    public function testShellSupportsDeepLinksWithoutLegacyAssets(): void
    {
        $this->withoutVite();
        User::whereKey($this->currentUserId)->update(['first_login' => false]);
        Auth::user()->refresh();
        foreach (['/nc', '/nc/buildings', '/nc/research', '/nc/more'] as $url) {
            $response = $this->get($url);
            $response->assertOk()->assertSee('nc-root')->assertDontSee('resources/js/ingame.js');
            $this->assertSame($this->currentUserId, $response->viewData('boot')['user']['id']);
        }
    }

    public function testGuestGetsJsonAuthenticationErrorAndPreservedLoginDestination(): void
    {
        Auth::logout();
        $this->getJson($this->stateUrl($this->planetService->getPlanetId()))->assertUnauthorized();
        $this->get('/nc/buildings?planet=123')->assertRedirect('/nc/login?' . http_build_query(['return' => '/nc/buildings?planet=123']));
    }

    public function testIndependentRequestPlanetsDoNotChangeLegacySession(): void
    {
        $first = $this->planetService->getPlanetId();
        $second = $this->secondPlanetService->getPlanetId();
        $this->withSession(['current_planet_id' => $first]);

        $this->getJson($this->stateUrl($second))->assertOk()->assertJsonPath('data.planet.id', $second);
        $this->assertSame($first, session('current_planet_id'));
        $this->getJson($this->stateUrl($first))->assertOk()->assertJsonPath('data.planet.id', $first);
        $this->assertSame($first, session('current_planet_id'));

        // 原版读取仍遵守 session；请求级覆盖不写入玩家记录。
        $legacyPlayer = new PlayerService($this->currentUserId);
        $this->assertSame($first, $legacyPlayer->getCurrentPlanetId());
    }

    public function testMissingForeignAndDestroyedPlanetsAreRejected(): void
    {
        $this->getJson('/nc/api/state')->assertUnprocessable();
        $this->getJson($this->stateUrl(2147483647))->assertNotFound();
        $foreign = $this->createForeignPlanet();
        $this->getJson($this->stateUrl($foreign->getPlanetId()))->assertNotFound();
        $this->act('upgrade', ['planet_id' => $foreign->getPlanetId(), 'object_id' => 1])->assertNotFound();
        $second = $this->secondPlanetService->getPlanetId();
        DB::table('planets')->where('id', $second)->update(['destroyed' => 1]);
        $this->act('upgrade', ['planet_id' => $second, 'object_id' => 1])->assertNotFound();
    }

    public function testCsrfIsRequiredEvenWhenFrameworkTestingMiddlewareSkipsIt(): void
    {
        $this->postJson('/nc/api/actions/upgrade', [
            'planet_id' => $this->planetService->getPlanetId(), 'object_id' => 1,
        ])->assertStatus(419);
        $this->assertSame(0, BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->count());
    }

    public function testWritesBindToExplicitPlanetAndCannotCancelAnotherPlanetsQueue(): void
    {
        $first = $this->planetService->getPlanetId();
        $second = $this->secondPlanetService->getPlanetId();
        $this->secondPlanetService->addResources(new Resources(10000, 10000, 10000));
        $this->withSession(['current_planet_id' => $first]);

        $this->act('upgrade', ['planet_id' => $second, 'object_id' => 1, 'cp' => $first])->assertOk();
        $item = BuildingQueue::where('planet_id', $second)->where('object_id', 1)->firstOrFail();
        $this->assertSame($first, session('current_planet_id'));
        $this->act('cancel-building', ['planet_id' => $first, 'queue_id' => $item->id])->assertNotFound();
        $this->assertSame(0, (int)$item->fresh()->canceled);
        $this->act('cancel-building', ['planet_id' => $second, 'queue_id' => $item->id])->assertOk();
        $this->assertSame(1, (int)$item->fresh()->canceled);
    }

    public function testDisplayedQueuedUpgradePriceMatchesChargedTargetLevel(): void
    {
        $this->planetService->addResources(new Resources(100000, 100000, 100000));
        $planet = $this->planetService->getPlanetId();
        $this->act('upgrade', ['object_id' => 1])->assertOk();
        $state = $this->getJson($this->stateUrl($planet, 'buildings'))->assertOk()->json('data');
        $object = collect($state['objects'])->firstWhere('id', 1);
        $expected = ObjectService::getObjectRawPrice('metal_mine', $object['target']);
        $this->assertEquals($expected->metal->get(), $object['price']['metal']);
        $this->act('upgrade', ['object_id' => 1])->assertOk();
        $queued = BuildingQueue::where('planet_id', $planet)->where('object_id', 1)->orderByDesc('id')->firstOrFail();
        $this->assertSame($object['target'], $queued->object_level_target);
        $this->assertEquals($object['price']['metal'], $queued->metal);
        $this->assertEquals($object['price']['crystal'], $queued->crystal);
    }

    public function testVacationsAndWrongObjectCategoriesCannotMutateGame(): void
    {
        $this->act('research', ['object_id' => 1])->assertUnprocessable();
        $this->act('produce', ['object_id' => 14, 'amount' => 1])->assertUnprocessable();
        User::whereKey($this->currentUserId)->update(['vacation_mode' => true]);
        $this->act('upgrade', ['object_id' => 1])->assertUnprocessable();
        $this->act('production', ['values' => [1 => 0]])->assertUnprocessable();
    }

    public function testProductionSettingsRejectInvalidEntriesAtomically(): void
    {
        $planet = $this->planetService->getPlanetId();
        $before = DB::table('planets')->where('id', $planet)->value('metal_mine_percent');
        $this->act('production', ['values' => [1 => 0, 99999 => 0]])->assertUnprocessable();
        $this->assertEquals($before, DB::table('planets')->where('id', $planet)->value('metal_mine_percent'));
        $this->act('production', ['values' => [1 => 11]])->assertUnprocessable();
        $this->act('production', ['values' => [1 => 5]])->assertOk();
        $this->assertSame(5, (int)DB::table('planets')->where('id', $planet)->value('metal_mine_percent'));
    }

    public function testAccelerationCannotExceedConfirmedCost(): void
    {
        $this->planetService->addResources(new Resources(100000, 100000, 100000));
        User::whereKey($this->currentUserId)->update(['dark_matter' => 10000]);
        $this->act('upgrade', ['object_id' => 1])->assertOk();
        $item = BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('building', 1)->firstOrFail();
        $this->act('halve-building', ['queue_id' => $item->id, 'max_cost' => 0])->assertStatus(409);
        $this->assertSame(10000, (int)User::findOrFail($this->currentUserId)->dark_matter);
        $this->assertSame(0, (int)$item->fresh()->dm_halved);
    }

    public function testDowngradeRequiresAnUnchangedQuote(): void
    {
        $this->planetService->setObjectLevel(1, 3);
        $this->planetService->addResources(new Resources(100000, 100000, 100000));
        $this->act('downgrade', ['object_id' => 1, 'quote' => 'stale'])->assertStatus(409);
        $this->assertSame(0, BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->count());
    }

    public function testStaleAccountHeaderRejectsActionBeforePlanetSettlement(): void
    {
        $this->postJson('/nc/api/actions/upgrade', [
            'planet_id' => $this->planetService->getPlanetId(), 'object_id' => 1,
        ], ['X-CSRF-TOKEN' => csrf_token(), 'X-NC-User' => (string)($this->currentUserId + 1)])
            ->assertStatus(409)->assertJsonPath('code', 'session_changed');
        $this->assertSame(0, BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->count());
    }

    public function testUnknownApiDoesNotReturnTheSpaShell(): void
    {
        $this->get('/nc/api/does-not-exist')->assertNotFound()->assertHeader('content-type', 'application/json');
    }

    public function testLegacyBridgeHasValidatedDestinationAndReturnAddress(): void
    {
        $planet = $this->planetService->getPlanetId();
        $this->get('/nc/legacy/rockets?' . http_build_query(['planet' => $planet, 'return' => 'https://evil.example/']))
            ->assertRedirect(route('facilities.index', ['openTech' => 44, 'nc_open' => 'rockets', 'nc_return' => '/nc', 'cp' => $planet]));
        $this->assertSame('/nc', session('nc_return'));
        $this->get('/nc/legacy/unknown')->assertNotFound();
    }

    public function testAllSixLocalesHaveTheSameClientVocabulary(): void
    {
        $keys = array_keys(__('nc', [], 'en'));
        foreach (['en', 'it', 'nl', 'fr', 'zh-CN', 'zh-TW'] as $locale) {
            $messages = __('nc', [], $locale);
            $this->assertSame($keys, array_keys($messages));
            foreach ($messages as $message) {
                $this->assertIsString($message);
                $this->assertNotSame('', $message);
            }
        }
    }
}
