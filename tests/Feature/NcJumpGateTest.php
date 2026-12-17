<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Factories\PlanetServiceFactory;
use OGame\Services\PlanetService;
use Tests\MoonTestCase;

class NcJumpGateTest extends MoonTestCase
{
    private PlanetService $targetMoon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->moonService->setObjectLevel(43, 1);
        $this->moonService->addUnit('small_cargo', 10);
        $this->targetMoon = app(PlanetServiceFactory::class)->createMoonForPlanet($this->secondPlanetService, 100000, 20);
        $this->targetMoon->setObjectLevel(43, 1);
    }

    /** @param array<string, mixed> $extra */
    private function jump(array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/nc/api/actions/jump', $extra + [
            'planet_id' => $this->moonService->getPlanetId(),
            'target' => $this->targetMoon->getPlanetId(),
            'ships' => [202 => 5],
        ], ['X-CSRF-TOKEN' => csrf_token()]);
    }

    public function testJumpTransfersConfirmedAmountsAndSetsBothCooldowns(): void
    {
        $this->jump()->assertOk();
        $this->moonService->reloadPlanet();
        $this->targetMoon->reloadPlanet();
        $this->assertSame(5, $this->moonService->getObjectAmount('small_cargo'));
        $this->assertSame(5, $this->targetMoon->getObjectAmount('small_cargo'));
        $this->assertGreaterThan(Date::now()->timestamp, $this->moonService->getJumpGateCooldown());
        $this->assertGreaterThan(Date::now()->timestamp, $this->targetMoon->getJumpGateCooldown());
        $this->jump()->assertUnprocessable();
        $this->targetMoon->reloadPlanet();
        $this->assertSame(5, $this->targetMoon->getObjectAmount('small_cargo'));
    }

    public function testJumpDoesNotSilentlyReduceTheConfirmedQuantity(): void
    {
        $this->jump(['ships' => [202 => 11]])->assertStatus(409);
        $this->jump(['ships' => [202 => -1]])->assertUnprocessable();
        $this->jump(['ships' => [212 => 1]])->assertUnprocessable();
        $this->moonService->reloadPlanet();
        $this->targetMoon->reloadPlanet();
        $this->assertSame(10, $this->moonService->getObjectAmount('small_cargo'));
        $this->assertSame(0, $this->targetMoon->getObjectAmount('small_cargo'));
    }

    public function testJumpDefaultRejectsForeignMoonsAndCanBeCleared(): void
    {
        $foreign = $this->createForeignMoon();
        $foreign->setObjectLevel(43, 1);
        $body = ['planet_id' => $this->moonService->getPlanetId()];
        $headers = ['X-CSRF-TOKEN' => csrf_token()];
        $this->postJson('/nc/api/actions/jump-default', $body + ['target' => $foreign->getPlanetId()], $headers)->assertUnprocessable();
        $this->postJson('/nc/api/actions/jump-default', $body + ['target' => $this->targetMoon->getPlanetId()], $headers)->assertOk();
        $this->moonService->reloadPlanet();
        $this->assertSame($this->targetMoon->getPlanetId(), $this->moonService->getDefaultJumpGateTargetId());
        $this->postJson('/nc/api/actions/jump-default', $body + ['target' => null], $headers)->assertOk();
        $this->moonService->reloadPlanet();
        $this->assertNull($this->moonService->getDefaultJumpGateTargetId());
    }
}
