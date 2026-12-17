<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use OGame\Models\Planet;
use OGame\Models\User;

/** 原版和简洁版共用保存规则；只保存锁内重新读取模型的变更字段。 */
class PlayerOptionsService
{
    public function save(int $userId, array $values): void
    {
        $preferences = [
            'settings_sort' => 'planet_sort',
            'settings_order' => 'planet_sort_order',
            'eventsShow' => 'fleet_event_display',
            'msgResultsPerPage' => 'messages_per_page',
            'auctioneerNotifications' => 'auctioneer_notifications',
            'disable_chat_bar' => 'hide_chat_bar',
            'disable_outlaw_warning' => 'hide_outlaw_warning',
            'showActivityMinutes' => 'show_galaxy_activity_minutes',
            'preserveSystemOnPlanetChange' => 'preserve_galaxy_system',
        ];
        $rules = [
            'settings_sort' => 'sometimes|required|integer|between:0,4',
            'settings_order' => 'sometimes|required|integer|in:0,1',
            'eventsShow' => 'sometimes|required|integer|in:1,2,3',
            'msgResultsPerPage' => 'sometimes|required|integer|in:10,25,50',
            'espionage_probes_amount' => 'sometimes|nullable|regex:/\A[0-9]{1,4}\z/|numeric|min:1',
            'new_username_username' => 'sometimes|nullable|string|max:20',
        ];
        foreach (array_keys(array_diff_key($preferences, $rules)) as $field) {
            $rules[$field] = 'sometimes|required|boolean';
        }

        $validation = Validator::make(array_intersect_key($values, $rules), $rules, [
            'espionage_probes_amount.min' => __('t_ingame.options.msg_probes_min_one'),
        ], [
            'espionage_probes_amount' => rtrim(__('t_ingame.options.spy_probes_amount'), ' :'),
            'new_username_username' => __('t_ingame.options.section_playername'),
            'eventsShow' => __('t_ingame.options.always_show_events'),
            'msgResultsPerPage' => __('t_ingame.options.msgs_per_page'),
        ]);
        $input = $validation->validate();
        $write = function () use ($userId, $input, $preferences) {
            DB::transaction(function () use ($userId, $input, $preferences) {
                $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
                $name = $input['new_username_username'] ?? null;
                if ($name !== null && $name !== $user->username) {
                    $player = new PlayerService($userId);
                    if (($last = $player->getLastUsernameChange()) && !$last->addWeek()->isPast()) {
                        $this->invalid('new_username_username', 'username_change_once_week');
                    }
                    $error = $player->isUsernameValid($name)['error'];
                    if ($error !== null) throw ValidationException::withMessages(['new_username_username' => $error]);
                    $user->username = $name;
                    $user->username_updated_at = now();
                }
                if (array_key_exists('espionage_probes_amount', $input)) {
                    $user->espionage_probes_amount = $input['espionage_probes_amount'] === null ? null : (int)$input['espionage_probes_amount'];
                }
                foreach ($preferences as $field => $attribute) {
                    if (array_key_exists($field, $input)) $user->{$attribute} = (int)$input[$field];
                }
                if ($user->isDirty()) $user->save();
            });
        };
        // 名称唯一性在两种设置入口之间串行核对；数据库唯一约束仍为最终保护。
        if (isset($input['new_username_username'])) Cache::lock('options:username', 30)->block(5, $write);
        else $write();
    }

    public function password(int $userId, array $input): void
    {
        DB::transaction(function () use ($userId, $input) {
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $current = $input['db_password'] ?? null;
            $next = $input['newpass1'] ?? null;
            if (!is_string($current) || !Hash::check($current, $user->password)) $this->invalid('db_password', 'msg_password_incorrect');
            if ($next !== ($input['newpass2'] ?? null)) $this->invalid('newpass2', 'msg_password_mismatch');
            $length = is_string($next) ? strlen($next) : 0;
            if ($length < 4 || $length > 128) $this->invalid('newpass1', 'msg_password_length_invalid');
            $user->forceFill(['password' => Hash::make($next)])->save();
        });
    }

    public function vacation(int $userId, bool $activate): void
    {
        Cache::lock('nc:fleet:write:' . $userId, 90)->block(5, function () use ($userId, $activate) {
            DB::transaction(function () use ($userId, $activate) {
                $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
                if ((bool)$user->vacation_mode === $activate) return;
                // 与派遣一致：先账号，再按 ID 锁定天体；锁内重新读取舰队及休假资格。
                Planet::where('user_id', $userId)->where('destroyed', 0)->orderBy('id')->lockForUpdate()->get();
                $player = new PlayerService($userId);
                if ($activate) {
                    if (!$player->canActivateVacationMode()) $this->invalid('vacation_mode', 'msg_vacation_fleets_in_transit');
                    $player->activateVacationMode();
                } else {
                    if (!$player->canDeactivateVacationMode()) $this->invalid('vacation_mode', 'msg_vacation_min_duration');
                    $player->deactivateVacationMode();
                }
            });
        });
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __('t_ingame.options.' . $message)]);
    }
}
