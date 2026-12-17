<?php

namespace OGame\Http\Controllers\Nc;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use OGame\Enums\Officer;
use OGame\Http\Controllers\Controller;
use OGame\Models\User;
use OGame\Services\OfficerService;

class PremiumController extends Controller
{
    public function __construct(private OfficerService $officers)
    {
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->snapshot($request->user())]);
    }

    private function snapshot(User $user): array
    {
        $rows = [];
        foreach (Officer::cases() as $officer) {
            $rows[] = [
                'id' => $officer->value,
                'name' => __('nc.officer_' . $officer->value),
                'effect' => __('nc.officerEffect_' . $officer->value),
                'weeklyCost' => $this->officers->getHireCost($officer),
                'expiresAt' => $user->{$officer->getExpiresAtColumn()}?->getTimestamp() ?? 0,
            ];
        }

        return [
            'serverTime' => now()->getTimestamp(),
            'balance' => (int)$user->dark_matter,
            'weekSeconds' => OfficerService::SECONDS_PER_WEEK,
            'maxWeeks' => OfficerService::MAX_WEEKS_PER_PURCHASE,
            'officers' => $rows,
            'staffEffect' => __('nc.officerStaffEffect'),
        ];
    }

    public function hire(Request $request): JsonResponse
    {
        abort_unless(hash_equals((string)$request->session()->token(), (string)$request->header('X-CSRF-TOKEN')), 419, __('nc.sessionExpired'));
        $values = $request->validate([
            'officer' => ['required', 'string', Rule::enum(Officer::class)],
            'weeks' => ['required', 'integer', 'between:1,' . OfficerService::MAX_WEEKS_PER_PURCHASE],
            'cost' => ['required', 'integer', 'min:1'],
            'balance' => ['required', 'integer', 'min:0'],
            'expiresAt' => ['required', 'integer', 'min:0'],
            'renew' => ['required', 'boolean'],
        ]);
        $officer = Officer::from($values['officer']);
        $weeks = (int)$values['weeks'];
        $data = DB::transaction(function () use ($request, $officer, $weeks, $values) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $expiry = $user->{$officer->getExpiresAtColumn()}?->getTimestamp() ?? 0;
            $cost = $this->officers->getHireCost($officer, $weeks);

            // 原到期值也用于识别已成交的重复确认，期间过期则重新确认雇用。
            abort_if($expiry !== (int)$values['expiresAt']
                || ($expiry > now()->getTimestamp()) !== (bool)$values['renew']
                || $cost !== (int)$values['cost']
                || (int)$user->dark_matter !== (int)$values['balance'], 409, __('nc.changed'));
            abort_unless($this->officers->canAfford($user, $officer, $weeks), 422, __('nc.officerInsufficient'));

            $this->officers->hire($user, $officer, $weeks);
            return $this->snapshot($user->refresh());
        }, 3);

        return response()->json(['data' => $data]);
    }
}
