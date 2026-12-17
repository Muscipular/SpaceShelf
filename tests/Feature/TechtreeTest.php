<?php

namespace Tests\Feature;

use OGame\Enums\CharacterClass;
use OGame\GameObjects\Models\Techtree\TechtreeLayout;
use OGame\Services\ObjectService;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\IsolatedAccountTestCase;

/**
 * Test that the tech tree works as expected.
 */
class TechtreeTest extends IsolatedAccountTestCase
{
    #[TestWith(['light_fighter'])]
    #[TestWith(['small_cargo'])]
    public function testShipTreeEdgesLeaveTheTopAndEnterTheBottomWithoutCrossingIcons(string $ship): void
    {
        $object = ObjectService::getObjectByMachineName($ship);
        $response = $this->get('ajax/techtree?tab=1&object_id=' . $object->id);
        $response->assertOk();
        $response->assertDontSee('initTechtree(', false);
        $layout = $response->viewData('layout');
        $this->assertInstanceOf(TechtreeLayout::class, $layout);
        $this->assertCount(6, $layout->nodes);
        $this->assertCount(5, $layout->edges);
        $this->assertEquals($layout->width / 2, $layout->nodes['t' . $object->id . 'l0']['x']);
        $labEdges = array_filter($layout->edges, fn ($edge) => $edge['source'] === 't31l1');
        $this->assertSame(['t113l1'], array_column($labEdges, 'target'));

        $half = intdiv(TechtreeLayout::ICON_SIZE, 2);
        foreach ($layout->edges as $edge) {
            $source = $layout->nodes[$edge['source']];
            $target = $layout->nodes[$edge['target']];
            $points = $edge['points'];
            [$startX, $startY] = $points[0];
            $last = array_key_last($points);
            [$endX, $endY] = $points[$last];
            $this->assertSame($source['y'] - $half, $startY);
            $this->assertLessThan($half, abs($source['x'] - $startX));
            $this->assertSame($startX, $points[1][0]);
            $this->assertLessThan($startY, $points[1][1]);
            $this->assertSame($target['y'] + $half, $endY);
            $this->assertLessThan($half, abs($target['x'] - $endX));
            $this->assertSame($endX, $points[$last - 1][0]);
            $this->assertGreaterThan($endY, $points[$last - 1][1]);
            $response->assertSee('transform="translate(' . $endX . ' ' . $endY . ')"', false);
            foreach (array_slice($edge['points'], 1) as $i => [$x2, $y2]) {
                [$x1, $y1] = $edge['points'][$i];
                foreach ($layout->nodes as $key => $node) {
                    if ($key === $edge['source'] || $key === $edge['target']) {
                        continue;
                    }
                    $this->assertTrue(
                        max($x1, $x2) < $node['x'] - $half || min($x1, $x2) > $node['x'] + $half ||
                        max($y1, $y2) < $node['y'] - $half || min($y1, $y2) > $node['y'] + $half,
                        "{$edge['source']} -> {$edge['target']} intersects {$key}"
                    );
                }
            }
        }
    }

    public function testEspionageProbeKeepsTheLabOnEachBranchThatNeedsIt(): void
    {
        $response = $this->get('ajax/techtree?tab=1&object_id=210');
        $response->assertOk();
        $edges = $response->viewData('layout')->edges;
        $inputs = fn (string $target) => array_column(array_filter($edges, fn ($edge) => $edge['target'] === $target), 'source');
        $this->assertEqualsCanonicalizing(['t21l3', 't115l3', 't106l2'], $inputs('t210l0'));
        $this->assertSame(['t113l1'], $inputs('t115l3'));
        $this->assertSame(['t31l1'], $inputs('t113l1'));
        $this->assertSame(['t31l3'], $inputs('t106l2'));
    }

    public function testImpulseDriveKeepsItsHigherDirectLabLevel(): void
    {
        $response = $this->get('ajax/techtree?tab=1&object_id=117');
        $response->assertOk();
        $edges = $response->viewData('layout')->edges;
        $direct = array_filter($edges, fn ($edge) => $edge['target'] === 't117l0');
        $this->assertEqualsCanonicalizing(['t113l1', 't31l2'], array_column($direct, 'source'));
    }

    /**
     * Verify that techtree techinfo popups for all objects return HTTP 200.
     */
    public function testTechtreeInfoPopups(): void
    {
        // Get all objects
        foreach (ObjectService::getObjects() as $object) {
            $response = $this->get('ajax/techtree?tab=2&object_id=' . $object->id);

            try {
                $response->assertStatus(200);
            } catch (AssertionFailedError $e) {
                $this->fail('AJAX techtree info page for "' . $object->title . '" does not return HTTP 200.');
            }
        }
    }

    /**
     * Verify that techtree applications popups for all objects return HTTP 200.
     */
    public function testTechtreeApplicationsPopupsHttp200(): void
    {
        // Get all objects
        $objectService = new ObjectService();

        foreach (ObjectService::getObjects() as $object) {
            $response = $this->get('ajax/techtree?tab=4&object_id=' . $object->id);

            try {
                $response->assertStatus(200);
            } catch (AssertionFailedError $e) {
                $this->fail('AJAX techtree applications page for "' . $object->title . '" does not return HTTP 200.');
            }
        }
    }

    /**
     * Verify that techtree applications popups for all objects return HTTP 200.
     */
    public function testTechtreeApplicationsPopupsLogic(): void
    {
        // User/planet without any levels/prerequisites.
        $object = ObjectService::getObjectByMachineName('laser_technology');

        $response = $this->get('ajax/techtree?tab=4&object_id=' . $object->id);
        // Assert that no prerequisites are met for any of the applications.
        $response->assertSee('data-prerequisites-met="false"', false);
        $response->assertDontSee('data-prerequisites-met="true"', false);

        // Set character class to Collector (required for Crawler)
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('No player found for planet.');
        }
        $user = $player->getUser();
        $user->character_class = CharacterClass::COLLECTOR->value;
        $user->save();

        // User/planet with all levels/prerequisites for laser technology applications.
        $this->planetSetObjectLevel('research_lab', 12);
        $this->planetSetObjectLevel('shipyard', 12);
        $this->playerSetResearchLevel('laser_technology', 12);
        $this->playerSetResearchLevel('energy_technology', 12);
        $this->playerSetResearchLevel('ion_technology', 12);
        $this->playerSetResearchLevel('hyperspace_technology', 8);
        $this->playerSetResearchLevel('shielding_technology', 8);
        $this->playerSetResearchLevel('combustion_drive', 4); // Required for Crawler
        $this->playerSetResearchLevel('armor_technology', 4); // Required for Crawler

        $response = $this->get('ajax/techtree?tab=4&object_id=' . $object->id);
        $content = $response->getContent();
        if ($content === false) {
            $this->fail('AJAX techtree applications page for "' . $object->title . '" does not return any content.');
        }
        $metCount = substr_count($content, 'data-prerequisites-met="true"');
        $notMetCount = substr_count($content, 'data-prerequisites-met="false"');

        // Assert that 5 applications are met and 1 is not (Battlecruiser missing hyperspace_drive).
        $this->assertEquals(5, $metCount);
        $this->assertEquals(1, $notMetCount);

        // Set hyperspace drive to level 5 so the battlecruiser application is also met.
        $this->playerSetResearchLevel('hyperspace_drive', 5);
        $response = $this->get('ajax/techtree?tab=4&object_id=' . $object->id);

        // Assert that all prerequisites are now met for all applications.
        $response->assertDontSee('data-prerequisites-met="false"', false);
        $response->assertSee('data-prerequisites-met="true"', false);
    }

    /**
     * Verify that defense types do not show speed, cargo, or fuel in techinfo.
     */
    public function testTechinfoPropertiesDefenseHiddenProperties(): void
    {
        // Get defense specific objects to test.
        $defenseObjects = ObjectService::getDefenseObjects();

        foreach ($defenseObjects as $defenseObject) {
            $response = $this->get('ajax/techtree?tab=2&object_id=' . $defenseObject->id);

            try {
                $response->assertStatus(200);
                $response->assertDontSee(['Speed','Cargo Capacity','Fuel usage (Deuterium)']);
            } catch (AssertionFailedError $e) {
                $this->fail('AJAX techinfo applications page for "' . $defenseObject->title . '"');
            }
        }
    }

    /**
     * Verify that non defense types do  show speed, cargo, or fuel in techinfo.
     */
    public function testTechinfoPropertiesNoneDefenseShowsHiddenDefenseProperties(): void
    {
        // Get non defense specific objects to test.
        $civilShipObjects = ObjectService::getCivilShipObjects();

        foreach ($civilShipObjects as $nonDefenseObject) {
            $response = $this->get('ajax/techtree?tab=2&object_id=' . $nonDefenseObject->id);

            try {
                $response->assertStatus(200);
                $response->assertSee(['Speed','Cargo Capacity','Fuel usage (Deuterium)']);
            } catch (AssertionFailedError $e) {
                $this->fail('AJAX techinfo applications page for "' . $nonDefenseObject->title . '"');
            }
        }
    }
}
