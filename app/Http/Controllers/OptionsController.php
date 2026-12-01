<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use OGame\Services\PlayerService;

class OptionsController extends OGameController
{
    /**
     * Shows the overview index page
     *
     * @param PlayerService $player
     * @return View
     */
    public function index(PlayerService $player): View
    {
        $this->setBodyId('preferences');

        $canUpdateUsername = true;
        if ($lastChange = $player->getLastUsernameChange()) {
            $canUpdateUsername = $lastChange->addWeek()->isPast();
        }

        return view('ingame.options.index')->with([
            'username' => $player->getUsername(),
            'current_email' => $player->getEmail(),
            'canUpdateUsername' => $canUpdateUsername,
            'player' => $player,
            'espionage_probes_amount' => $player->getEspionageProbesAmount(),
        ]);
    }

    /**
     * Process change username submit request.
     *
     * @param string $name
     * @param PlayerService $player
     *
     * @return string|null
     */
    private function usernameError(string $name, PlayerService $player): ?string
    {
        if (($lastChange = $player->getLastUsernameChange()) && !$lastChange->addWeek()->isPast()) {
            return __('t_ingame.options.username_change_once_week');
        }

        return $player->isUsernameValid($name)['error'];
    }

    /**
     * Process vacation mode activation/deactivation request.
     *
     * @param Request $request
     * @param PlayerService $player
     *
     * @return RedirectResponse
     */
    public function saveVacationMode(Request $request, PlayerService $player): RedirectResponse
    {
        $input = $request->validate(['vacation_mode' => 'required|boolean']);
        $activate = (bool) $input['vacation_mode'];
        $redirect = redirect()->route('options.index');

        if ($activate === $player->isInVacationMode()) {
            return $redirect;
        }

        if ($activate) {
            if (!$player->canActivateVacationMode()) {
                return $redirect->with('error', __('t_ingame.options.msg_vacation_fleets_in_transit'));
            }

            $player->activateVacationMode();
            return $redirect->with('success', __('t_ingame.options.msg_vacation_activated'));
        }

        if (!$player->canDeactivateVacationMode()) {
            return $redirect->with('error', __('t_ingame.options.msg_vacation_min_duration'));
        }

        $player->deactivateVacationMode();
        return $redirect->with('success', __('t_ingame.options.msg_vacation_deactivated'));
    }

    /**
     * Process password change request.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function changePassword(Request $request, PlayerService $player): RedirectResponse
    {
        $currentPassword = $request->input('db_password');
        $newPassword = $request->input('newpass1');
        $confirmPassword = $request->input('newpass2');
        $redirect = redirect()->route('options.index');

        if (!is_string($currentPassword) || !Hash::check($currentPassword, $player->getUser()->password)) {
            return $redirect->with('error', __('t_ingame.options.msg_password_incorrect'));
        }

        if ($newPassword !== $confirmPassword) {
            return $redirect->with('error', __('t_ingame.options.msg_password_mismatch'));
        }

        $length = is_string($newPassword) ? strlen($newPassword) : 0;
        if ($length < 4 || $length > 128) {
            return $redirect->with('error', __('t_ingame.options.msg_password_length_invalid'));
        }

        $player->getUser()->forceFill(['password' => Hash::make($newPassword)])->save();

        return $redirect->with('success', __('t_ingame.options.msg_settings_saved'));
    }

    /**
     * Validate and save the settings form in one write.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function save(Request $request, PlayerService $player): RedirectResponse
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

        $redirect = redirect()->route('options.index');
        $validation = Validator::make($request->only(array_keys($rules)), $rules, [
            'espionage_probes_amount.min' => __('t_ingame.options.msg_probes_min_one'),
        ], [
            'espionage_probes_amount' => rtrim(__('t_ingame.options.spy_probes_amount'), ' :'),
            'new_username_username' => __('t_ingame.options.section_playername'),
            'eventsShow' => __('t_ingame.options.always_show_events'),
            'msgResultsPerPage' => __('t_ingame.options.msgs_per_page'),
        ]);
        if ($validation->fails()) {
            $oldInput = array_filter($request->only(array_keys($rules)), static fn ($value) => is_scalar($value) || $value === null);
            return $redirect->with('error', $validation->errors()->first())->withInput($oldInput);
        }

        $input = $validation->validated();
        $name = $input['new_username_username'] ?? null;
        if ($name !== null && ($error = $this->usernameError($name, $player)) !== null) {
            return $redirect->with('error', $error)->withInput($input);
        }

        if ($name !== null) {
            $player->setUsername($name);
        }
        if (array_key_exists('espionage_probes_amount', $input)) {
            $amount = $input['espionage_probes_amount'];
            $player->setEspionageProbesAmount($amount === null ? null : (int) $amount);
        }
        $user = $player->getUser();
        foreach ($preferences as $field => $attribute) {
            if (isset($input[$field])) {
                $user->{$attribute} = (int) $input[$field];
            }
        }

        if ($input === []) {
            return $redirect;
        }
        $player->save();
        return $redirect->with('success', __('t_ingame.options.msg_settings_saved'));
    }
}
