<?php

namespace OGame\Http\Controllers\Nc;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OGame\Http\Controllers\Controller;
use OGame\Services\PlayerOptionsService;
use OGame\Services\PlayerService;

class OptionsController extends Controller
{
    private const FIELDS = [
        'settings_sort' => ['planet_sort', 0, 'sort_planets_by'],
        'settings_order' => ['planet_sort_order', 0, 'sort_sequence'],
        'eventsShow' => ['fleet_event_display', 2, 'always_show_events'],
        'msgResultsPerPage' => ['messages_per_page', 10, 'msgs_per_page'],
        'espionage_probes_amount' => ['espionage_probes_amount', null, 'spy_probes_amount'],
        'auctioneerNotifications' => ['auctioneer_notifications', true, 'auctioneer_notifications'],
        'disable_chat_bar' => ['hide_chat_bar', false, 'disable_chat_bar'],
        'disable_outlaw_warning' => ['hide_outlaw_warning', false, 'disable_outlaw_warning'],
        'showActivityMinutes' => ['show_galaxy_activity_minutes', true, 'detailed_activity'],
        'preserveSystemOnPlanetChange' => ['preserve_galaxy_system', false, 'preserve_galaxy_system'],
    ];

    public function index(Request $request): JsonResponse
    {
        // 不解析 planet_id、不结算星球；只读取当前账号及其可操作资格。
        $player = new PlayerService($request->user()->id);
        $user = $player->getUser();
        $values = $labels = [];
        foreach (self::FIELDS as $field => [$attribute, $default, $label]) {
            $value = $user->{$attribute} ?? $default;
            $values[$field] = $value === null ? null : (is_bool($default) ? (bool)$value : (int)$value);
            $labels[$field] = rtrim(__('t_ingame.options.' . $label), ' :：');
        }
        $choices = [];
        foreach ([
            'settings_sort' => [0 => 'sort_emergence', 1 => 'sort_coordinates', 2 => 'sort_alphabet', 3 => 'sort_size', 4 => 'sort_used_fields'],
            'settings_order' => [0 => 'sort_order_up', 1 => 'sort_order_down'],
            'eventsShow' => [1 => 'events_hide', 2 => 'events_above', 3 => 'events_below'],
        ] as $field => $items) {
            $choices[$field] = array_map(fn ($value, $key) => ['value' => $key, 'label' => __('t_ingame.options.' . $value)], array_values($items), array_keys($items));
        }
        $choices['msgResultsPerPage'] = array_map(fn ($value) => ['value' => $value, 'label' => (string)$value], [10, 25, 50]);
        $nextName = $player->getLastUsernameChange()?->addWeek();
        $active = $player->isInVacationMode();
        $allowed = $active ? $player->canDeactivateVacationMode() : $player->canActivateVacationMode();
        return response()->json(['data' => [
            'serverTime' => now()->timestamp, 'csrf' => csrf_token(),
            'username' => $user->username, 'email' => $user->email, 'locale' => app()->getLocale(),
            'renameAt' => $nextName?->timestamp, 'canRename' => $nextName === null || $nextName->isPast(),
            'preferences' => $values, 'labels' => $labels, 'choices' => $choices,
            'planets' => array_values(array_map(fn ($planet) => [
                'id' => $planet->getPlanetId(), 'name' => $planet->getPlanetName(),
                'coordinates' => $planet->getPlanetCoordinates()->asString(), 'moon' => $planet->isMoon(),
            ], $player->planets->sidebarBodies())),
            'vacation' => ['active' => $active, 'until' => $player->getVacationModeUntil()?->timestamp,
                'allowed' => $allowed, 'reason' => $allowed ? null : __('t_ingame.options.' . ($active ? 'msg_vacation_min_duration' : 'msg_vacation_fleets_in_transit'))],
        ]]);
    }

    public function preferences(Request $request, PlayerOptionsService $options): JsonResponse
    {
        $this->csrf($request);
        $options->save($request->user()->id, $request->only(array_keys(self::FIELDS)));
        return $this->saved();
    }

    public function username(Request $request, PlayerOptionsService $options): JsonResponse
    {
        $this->csrf($request);
        $input = $request->validate(['new_username_username' => ['required', 'string', 'max:20']]);
        $options->save($request->user()->id, $input);
        return $this->saved();
    }

    public function password(Request $request, PlayerOptionsService $options): JsonResponse
    {
        $this->csrf($request);
        $options->password($request->user()->id, $request->only(['db_password', 'newpass1', 'newpass2']));
        return $this->saved();
    }

    public function vacation(Request $request, PlayerOptionsService $options): JsonResponse
    {
        $this->csrf($request);
        $input = $request->validate(['vacation_mode' => ['required', 'boolean']]);
        $options->vacation($request->user()->id, (bool)$input['vacation_mode']);
        return response()->json(['message' => __('t_ingame.options.' . ($input['vacation_mode'] ? 'msg_vacation_activated' : 'msg_vacation_deactivated'))]);
    }

    private function csrf(Request $request): void
    {
        abort_unless(hash_equals((string)$request->session()->token(), (string)$request->header('X-CSRF-TOKEN')), 419, __('nc.sessionExpired'));
    }

    private function saved(): JsonResponse
    {
        return response()->json(['message' => __('t_ingame.options.msg_settings_saved')]);
    }
}
