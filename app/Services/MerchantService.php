<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\DB;
use OGame\Models\Resources;
use RuntimeException;

/**
 * Class MerchantService
 *
 * Handles all merchant-related operations including:
 * - Calculating trade rates
 * - Executing resource trades
 * - Managing dark matter costs
 *
 * @package OGame\Services
 */
class MerchantService
{
    /**
     * Dark matter cost to call a merchant.
     */
    public const DARK_MATTER_COST = 3500;

    /**
     * Call a merchant.
     *
     * @param PlayerService $player
     * @param string $merchantType ('metal', 'crystal', or 'deuterium')
     * @return array{success: bool, message: string, tradeRates?: array{give: string, receive: array<string, array{rate: float, display: string}>}}
     * @throws Exception
     */
    public static function callMerchant(PlayerService $player, string $merchantType): array
    {
        return app(MerchantTradingService::class)->execute($player->getId(), 'call', ['type' => $merchantType], (string)\Illuminate\Support\Str::uuid());
    }

    /**
     * Generate randomized trade rates for a merchant.
     * Based on OGame mechanics: The resource being sold always has its maximum value.
     * The two resources you can receive have variable rates with weighted probabilities.
     *
     * Rates follow a triangular distribution:
     * - Metal: 2.10 to 3.00 (sold resource always 3.00)
     * - Crystal: 1.40 to 2.00 (sold resource always 2.00)
     * - Deuterium: 0.70 to 1.00 (sold resource always 1.00)
     *
     * The median rate is 2.70:1.80:0.90, with 3.00:2.00:1.00 having highest probability (14.97%).
     *
     * @param string $merchantType
     * @return array{give: string, receive: array<string, array{rate: float, display: string}>}
     */
    public static function generateTradeRates(string $merchantType): array
    {
        $rates = [];
        $rates['give'] = $merchantType;
        $rates['receive'] = [];

        // The merchant takes the specified resource type and gives the other two
        $receiveTypes = array_diff(['metal', 'crystal', 'deuterium'], [$merchantType]);

        foreach ($receiveTypes as $receiveType) {
            // Generate a random rate using weighted triangular distribution
            $rate = self::generateWeightedRate($receiveType);

            $rates['receive'][$receiveType] = [
                'rate' => round($rate, 2),  // Display with 2 decimal places
                'display' => self::formatTradeRate($merchantType, $receiveType, $rate),
            ];
        }

        return $rates;
    }

    /**
     * Generate a weighted random rate for a resource type.
     * Uses triangular distribution where 3.00:2.00:1.00 has the highest probability (14.97%).
     *
     * Rate ranges:
     * - Metal: 2.10 to 3.00 (in 0.03 increments)
     * - Crystal: 1.40 to 2.00 (in 0.02 increments)
     * - Deuterium: 0.70 to 1.00 (in 0.01 increments)
     *
     * @param string $resourceType
     * @return float
     */
    private static function generateWeightedRate(string $resourceType): float
    {
        // Define rate ranges and increments based on resource type
        $ranges = [
            'metal' => ['min' => 2.10, 'max' => 3.00, 'increment' => 0.03],
            'crystal' => ['min' => 1.40, 'max' => 2.00, 'increment' => 0.02],
            'deuterium' => ['min' => 0.70, 'max' => 1.00, 'increment' => 0.01],
        ];

        $range = $ranges[$resourceType];
        $min = $range['min'];
        $max = $range['max'];
        $increment = $range['increment'];

        // Calculate number of steps
        $steps = round(($max - $min) / $increment);

        // Generate weights for triangular distribution
        // Weights increase from 1 to (steps+1), then decrease symmetrically
        // The maximum value has the highest weight
        $weights = [];
        $totalWeight = 0;

        for ($i = 0; $i <= $steps; $i++) {
            // Triangular distribution: weight increases to middle, then decreases
            // Maximum value (at $i = $steps) gets highest weight
            if ($i <= $steps / 2) {
                $weight = $i + 1;
            } else {
                $weight = $steps - $i + 1;
            }

            // Maximum value (3.00, 2.00, 1.00) gets extra weight for 14.97% probability
            if ($i == $steps) {
                $weight = round($weight * 3.14);  // Boost to achieve ~15% probability
            }

            $weights[$i] = $weight;
            $totalWeight += $weight;
        }

        // Select a random weighted index
        $randomValue = rand(1, (int)$totalWeight);
        $cumulativeWeight = 0;

        foreach ($weights as $index => $weight) {
            $cumulativeWeight += $weight;
            if ($randomValue <= $cumulativeWeight) {
                return round($min + ($index * $increment), 2);
            }
        }

        // Fallback (should never reach here)
        return $max;
    }

    /**
     * Get the base rate for a resource type.
     * Base rates represent relative resource values: Metal=3, Crystal=2, Deuterium=1
     *
     * @param string $resourceType
     * @return float
     */
    public static function getBaseRate(string $resourceType): float
    {
        return match ($resourceType) {
            'metal' => 3.00,
            'crystal' => 2.00,
            'deuterium' => 1.00,
            default => 1.00,
        };
    }

    /**
     * Format a trade rate for display (e.g., "1,000 deuterium = 2,400 metal").
     *
     * @param string $giveType
     * @param string $receiveType
     * @param float $rate
     * @return string
     */
    private static function formatTradeRate(string $giveType, string $receiveType, float $rate): string
    {
        $baseAmount = 1000;
        $giveRate = self::getBaseRate($giveType);
        $receiveAmount = (int)round($baseAmount * $rate / $giveRate);

        return number_format($baseAmount) . ' ' . ucfirst($giveType) .
               ' = ' .
               number_format($receiveAmount) . ' ' . ucfirst($receiveType);
    }

    /**
     * Execute a resource trade with the merchant.
     *
     * Exchange rate is fetched from the server-side cache to prevent frontend spoofing.
     * Supports trading into multiple receive resources in a single transaction.
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @param string $giveResource
     * @param array<string, int> $receiveResources Map of resource name => desired amount to receive
     * @param int $giveAmount Maximum amount of give_resource the player is willing to spend
     * @return array{success: bool, message: string, given?: int, received?: array<string, int>}
     */
    public static function executeTrade(
        PlayerService $player,
        PlanetService $planet,
        string $giveResource,
        array $receiveResources,
        int $giveAmount
    ): array {
        return app(MerchantTradingService::class)->execute($player->getId(), 'trade', [
            'planet_id' => $planet->getPlanetId(), 'give_resource' => $giveResource,
            'give_amount' => $giveAmount, 'receive_resources' => $receiveResources,
        ], (string)\Illuminate\Support\Str::uuid());
    }

    /**
     * Add expedition merchant bonus to player.
     * Expeditions only call RESOURCE TRADERS (metal/crystal/deuterium), never scrap merchants.
     *
     * Behavior:
     * - If no active resource trader: Call a random resource trader for free
     * - If active resource trader exists: Keep same type, potentially improve rates (never worsen)
     *
     * @param PlayerService $player
     * @return array{improved: bool, merchant_type: string, called_new: bool}
     */
    public static function addExpeditionBonus(PlayerService $player): array
    {
        return app(MerchantTradingService::class)->expedition($player);
    }

    /**
     * Use one expedition bonus merchant call.
     *
     * NOTE: This function is currently unused as expeditions now immediately call
     * a resource trader via addExpeditionBonus() rather than granting bonus credits.
     * Kept for potential future use or backwards compatibility.
     *
     * @param PlayerService $player
     * @return bool True if bonus was used, false if no bonuses available
     * @deprecated Expeditions now immediately call merchants instead of granting bonuses
     */
    public static function useExpeditionBonus(PlayerService $player): bool
    {
        $user = $player->getUser();

        if ($user->merchant_expedition_bonuses > 0) {
            $user->merchant_expedition_bonuses--;
            $user->save();
            return true;
        }

        return false;
    }
}
