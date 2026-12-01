<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Hash;
use OGame\Models\User;
use OGame\Services\MessageService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Test options page functionality.
 */
class OptionsTest extends IsolatedAccountTestCase
{
    /**
     * Test that options page loads successfully.
     */
    public function testOptionsPageLoads(): void
    {
        $response = $this->get('/options');
        $response->assertStatus(200);
        $response->assertSee('Options');
    }

    /**
     * Test that saving espionage probes amount persists the value.
     */
    public function testSaveEspionageProbesAmount(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Initially should be null
        $this->assertNull($playerService->getEspionageProbesAmount());

        // Save a value
        $response = $this->post('/options', [
            'espionage_probes_amount' => '10',
            'db_password' => 'password',
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect('/options');
        $response->assertSessionHas('success');

        // Reload player service to get fresh data
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Verify the value was saved
        $this->assertEquals(10, $playerService->getEspionageProbesAmount());
        $this->assertTrue(Hash::check('password', User::findOrFail($this->currentUserId)->password));
    }

    public function testPlanetSortingIsSavedAndAppliedToSidebar(): void
    {
        $firstPlanetId = $this->planetService->getPlanetId();
        $this->assertNotNull($this->secondPlanetService);
        $secondPlanetId = $this->secondPlanetService->getPlanetId();

        $this->post('/options', [
            'settings_sort' => '0',
            'settings_order' => '1',
            'espionage_probes_amount' => '8',
            '_token' => csrf_token(),
        ])->assertRedirect('/options')->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id' => $this->currentUserId,
            'planet_sort' => 0,
            'planet_sort_order' => 1,
            'espionage_probes_amount' => 8,
        ]);

        $this->get('/options')
            ->assertOk()
            ->assertSee('<select id="planet-sort" name="settings_sort" class="w200">', false)
            ->assertSee('data-planet-id="' . $secondPlanetId . '" id="planet-1"', false)
            ->assertSee('data-planet-id="' . $firstPlanetId . '" id="planet-2"', false);
    }

    public function testPasswordCanBeChangedSeparately(): void
    {
        $this->post('/options/password', [
            'db_password' => 'password',
            'newpass1' => 'new-password',
            'newpass2' => 'new-password',
            '_token' => csrf_token(),
        ])->assertRedirect('/options')->assertSessionHas('success');

        $this->assertTrue(Hash::check('new-password', User::findOrFail($this->currentUserId)->password));
    }

    public function testDisplayPreferencesAreSavedAndUsed(): void
    {
        $this->post('/options', [
            'eventsShow' => '1',
            'msgResultsPerPage' => '25',
            'disable_chat_bar' => '1',
            'disable_outlaw_warning' => '1',
            'showActivityMinutes' => '0',
            'preserveSystemOnPlanetChange' => '1',
            'auctioneerNotifications' => '0',
            '_token' => csrf_token(),
        ])->assertRedirect('/options')->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id' => $this->currentUserId,
            'fleet_event_display' => 1,
            'messages_per_page' => 25,
            'hide_chat_bar' => true,
            'hide_outlaw_warning' => true,
            'show_galaxy_activity_minutes' => false,
            'preserve_galaxy_system' => true,
            'auctioneer_notifications' => false,
        ]);

        $this->get('/options')->assertOk()
            ->assertSee('<select id="events-show" name="eventsShow" class="w200">', false)
            ->assertSee('<option value="25" selected>25</option>', false)
            ->assertSee('reloadEventbox.detailOpenApplied = true;', false)
            ->assertSee('style="display: none !important;"', false);

        $player = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $messages = new MessageService($player);
        $this->assertSame(25, $messages->getMessagesForTab('system', 'system')['pagination']['perPage']);
    }

    public function testInvalidProbeCountDoesNotPartiallySaveOtherSettings(): void
    {
        $this->post('/options', [
            'espionage_probes_amount' => '10.5',
            'msgResultsPerPage' => '50',
            '_token' => csrf_token(),
        ])->assertRedirect('/options')->assertSessionHas('error');

        $this->assertDatabaseHas('users', [
            'id' => $this->currentUserId,
            'espionage_probes_amount' => null,
            'messages_per_page' => 10,
        ]);
    }

    public function testUsernameChangeEnforcesCooldownOnSave(): void
    {
        $this->post('/options', [
            'new_username_username' => 'RenamedPlayer',
            'espionage_probes_amount' => '6',
            '_token' => csrf_token(),
        ])->assertRedirect('/options')->assertSessionHas('success');

        $this->post('/options', [
            'new_username_username' => 'AnotherName',
            'espionage_probes_amount' => '8',
            '_token' => csrf_token(),
        ])->assertRedirect('/options')->assertSessionHas('error');

        $this->assertDatabaseHas('users', [
            'id' => $this->currentUserId,
            'username' => 'RenamedPlayer',
            'espionage_probes_amount' => 6,
        ]);
    }

    /**
     * Test that saving empty espionage probes amount clears the value.
     */
    public function testSaveEspionageProbesAmountEmpty(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Set an initial value
        $playerService->setEspionageProbesAmount(10);
        $playerService->save();

        // Verify it's set
        $this->assertEquals(10, $playerService->getEspionageProbesAmount());

        // Save empty value
        $response = $this->post('/options', [
            'espionage_probes_amount' => '',
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect('/options');

        // Reload player service to get fresh data
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Verify the value was cleared
        $this->assertNull($playerService->getEspionageProbesAmount());
    }

    /**
     * Test that saved espionage probes amount is displayed in the options view.
     */
    public function testEspionageProbesAmountDisplayedInView(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Set a value
        $playerService->setEspionageProbesAmount(15);
        $playerService->save();

        // Load the options page
        $response = $this->get('/options');
        $response->assertStatus(200);

        // Check that the value is in the input field
        $response->assertSee('value="15"', false);
    }

    /**
     * Test that invalid espionage probes amount (less than 1) shows error.
     */
    public function testSaveEspionageProbesAmountInvalid(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Try to save invalid value (0)
        $response = $this->post('/options', [
            'espionage_probes_amount' => '0',
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect('/options');
        $response->assertSessionHas('error');

        // Verify the value was not saved
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $this->assertNull($playerService->getEspionageProbesAmount());
    }
}
