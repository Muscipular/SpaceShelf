<?php

namespace Tests\Feature;

use Tests\IsolatedAccountTestCase;

class GalaxyPageTest extends IsolatedAccountTestCase
{
    public function testGalaxyPageRendersAllianceSystemConfiguration(): void
    {
        $this->get('/galaxy')
            ->assertOk()
            ->assertSee('window.allianceSystemConfig', false)
            ->assertSee('planetId: ' . $this->currentPlanetId, false);
    }

    public function testGalaxyConfigurationUsesSelectedPlanet(): void
    {
        $this->assertNotNull($this->secondPlanetService);
        $planetId = $this->secondPlanetService->getPlanetId();

        $this->get('/galaxy?cp=' . $planetId)
            ->assertOk()
            ->assertSee('planetId: ' . $planetId, false);
    }
}
