<?php

namespace OGame\Services\Nc;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

class UnitActions
{
    public function once(Request $request, string $action, Closure $execute): array
    {
        $rules = $action === 'produce-units' ? [
            'object_id' => ['required', 'integer'], 'amount' => ['required', 'integer', 'between:1,2147483647'],
        ] : ['queue_id' => ['required', 'integer', 'min:1'], 'max_cost' => ['required', 'integer', 'min:0']];
        return $this->record($request, $action, $rules, $execute);
    }

    public function record(Request $request, string $action, array $rules, Closure $execute): array
    {
        $input = $request->validate($rules + [
            'request_id' => ['required', 'uuid'], 'issued_at' => ['required', 'integer'],
            'planet_id' => ['required', 'integer', 'min:1'],
        ]);
        foreach ($input as $key => &$value) {
            if (!in_array($key, ['request_id', 'revision'], true)) {
                $value = (int)$value;
            }
        }
        unset($value);
        ksort($input);
        $fingerprint = hash('sha256', json_encode([$action, $input], JSON_THROW_ON_ERROR));
        $pendingMessage = in_array($action, FacilityActions::ACTIONS, true) ? __('nc.merchantUnknown') : __('nc.unitCheckResult');
        $key = 'nc:unit:receipt:' . $request->user()->id . ':' . $input['request_id'];
        try {
            return Cache::lock('nc:unit:write:' . $request->user()->id, 90)->block(5, function () use ($key, $input, $fingerprint, $execute, $pendingMessage) {
                $receipt = Cache::get($key);
                if ($receipt !== null) {
                    abort_unless(hash_equals($receipt['fingerprint'], $fingerprint), 409, __('nc.changed'));
                    abort_unless($receipt['state'] === 'done', 409, $pendingMessage);
                    return $receipt['data'];
                }
                abort_unless($input['issued_at'] >= Date::now()->timestamp - 900
                    && $input['issued_at'] <= Date::now()->timestamp + 60, 409, __('nc.changed'));
                // 在业务事务之前落下未知结果标记；异常中断也不能重复执行。
                abort_unless(Cache::add($key, ['state' => 'pending', 'fingerprint' => $fingerprint], 86400), 409, $pendingMessage);
                $data = $execute();
                Cache::put($key, ['state' => 'done', 'fingerprint' => $fingerprint, 'data' => $data], 86400);
                return $data;
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            abort(409, $pendingMessage);
        }
    }
}
