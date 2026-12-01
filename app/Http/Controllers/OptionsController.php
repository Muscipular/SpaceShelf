<?php

namespace OGame\Http\Controllers;

use Exception;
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
     * @param Request $request
     * @param PlayerService $player
     *
     * @return array<string,string>
     * @throws Exception
     */
    public function processChangeUsername(Request $request, PlayerService $player): array|null
    {
        $name = $request->input('new_username_username');
        if (!empty($name)) {
            // Check if username validates.
            $validationResult = $player->isUsernameValid($name);
            if (!$validationResult['valid']) {
                return array('error' => $validationResult['error']);
            }

            // Update username
            $player->setUsername($name);
            $player->save();

            return array('success' => __('t_ingame.options.msg_settings_saved'));
        }

        return array();
    }

    /**
     * Process vacation mode activation/deactivation request.
     *
     * @param Request $request
     * @param PlayerService $player
     *
     * @return array<string,string>
     */
    public function processVacationMode(Request $request, PlayerService $player): array
    {
        $vacationModeChecked = $request->has('urlaubs_modus');

        // If player is currently in vacation mode
        if ($player->isInVacationMode()) {
            // Player wants to deactivate vacation mode
            if (!$vacationModeChecked) {
                if ($player->canDeactivateVacationMode()) {
                    $player->deactivateVacationMode();
                    return array('success' => __('t_ingame.options.msg_vacation_deactivated'));
                } else {
                    return array('error' => __('t_ingame.options.msg_vacation_min_duration'));
                }
            }
            // If checkbox is still checked while in vacation mode, do nothing
            return array();
        } else {
            // Player is not in vacation mode and wants to activate it
            if ($vacationModeChecked) {
                if ($player->canActivateVacationMode()) {
                    $player->activateVacationMode();
                    return array('success' => __('t_ingame.options.msg_vacation_activated'));
                } else {
                    return array('error' => __('t_ingame.options.msg_vacation_fleets_in_transit'));
                }
            }
        }

        return array();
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
     * Save general and planet display preferences together when submitted.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return array<string,string>|null
     */
    private function processPreferences(Request $request, PlayerService $player): array|null
    {
        $sorting = Validator::make($request->only(['settings_sort', 'settings_order']), [
            'settings_sort' => 'sometimes|required|integer|between:0,4',
            'settings_order' => 'sometimes|required|integer|in:0,1',
        ]);
        if ($sorting->fails()) {
            return ['error' => $sorting->errors()->first()];
        }

        $sort = $sorting->validated();
        $hasProbesAmount = $request->has('espionage_probes_amount');

        if (!$hasProbesAmount && $sort === []) {
            return null;
        }

        if ($hasProbesAmount) {
            $amount = $request->input('espionage_probes_amount');
            $amount = ($amount === '' || $amount === null) ? null : (int) $amount;
            if ($amount !== null && $amount < 1) {
                return ['error' => __('t_ingame.options.msg_probes_min_one')];
            }
            $player->setEspionageProbesAmount($amount);
        }

        $user = $player->getUser();
        if (isset($sort['settings_sort'])) {
            $user->planet_sort = (int) $sort['settings_sort'];
        }
        if (isset($sort['settings_order'])) {
            $user->planet_sort_order = (int) $sort['settings_order'];
        }
        $player->save();

        return ['success' => __('t_ingame.options.msg_settings_saved')];
    }

    /**
     * Save handler for index() form.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function save(Request $request, PlayerService $player): RedirectResponse
    {
        if ($request->has('auctioneerNotifications')) {
            $player->getUser()->forceFill(['auctioneer_notifications' => $request->boolean('auctioneerNotifications')])->save();
        }
        // Define change handlers.
        $change_handlers = [
            'processChangeUsername',
            'processVacationMode',
            'processPreferences',
        ];

        // Loop through change handlers, execute them and if it triggers
        // return its message.
        foreach ($change_handlers as $method) {
            $change_handler = $this->{$method}($request, $player);
            if ($change_handler) {
                if (!empty($change_handler['success_logout'])) {
                    return redirect()->route('options.index')->with('success_logout', $change_handler['success_logout']);
                }

                if (!empty($change_handler[ 'success'])) {
                    return redirect()->route('options.index')->with('success', $change_handler['success']);
                }

                if (!empty($change_handler[ 'error'])) {
                    return redirect()->route('options.index')->with('error', $change_handler['error']);
                }
            }
        }

        // No actual change has been detected, return to index page.
        return redirect()->route('options.index');
    }
}
