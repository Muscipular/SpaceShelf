<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Services\PlayerService;
use OGame\Services\PlayerOptionsService;
use Illuminate\Validation\ValidationException;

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

    public function saveVacationMode(Request $request, PlayerService $player, PlayerOptionsService $options): RedirectResponse
    {
        $input = $request->validate(['vacation_mode' => 'required|boolean']);
        try {
            $options->vacation($player->getId(), (bool)$input['vacation_mode']);
        } catch (ValidationException $error) {
            return redirect()->route('options.index')->with('error', $error->validator->errors()->first());
        }
        return redirect()->route('options.index')->with('success', __('t_ingame.options.' . ($input['vacation_mode'] ? 'msg_vacation_activated' : 'msg_vacation_deactivated')));
    }

    public function changePassword(Request $request, PlayerService $player, PlayerOptionsService $options): RedirectResponse
    {
        try {
            $options->password($player->getId(), $request->only(['db_password', 'newpass1', 'newpass2']));
        } catch (ValidationException $error) {
            return redirect()->route('options.index')->with('error', $error->validator->errors()->first());
        }
        return redirect()->route('options.index')->with('success', __('t_ingame.options.msg_settings_saved'));
    }

    public function save(Request $request, PlayerService $player, PlayerOptionsService $options): RedirectResponse
    {
        $input = $request->only(['settings_sort', 'settings_order', 'eventsShow', 'msgResultsPerPage', 'espionage_probes_amount', 'new_username_username', 'auctioneerNotifications', 'disable_chat_bar', 'disable_outlaw_warning', 'showActivityMinutes', 'preserveSystemOnPlanetChange']);
        try {
            $options->save($player->getId(), $input);
        } catch (ValidationException $error) {
            return redirect()->route('options.index')->with('error', $error->validator->errors()->first())
                ->withInput(array_filter($input, static fn ($value) => is_scalar($value) || $value === null));
        }
        return redirect()->route('options.index')->with('success', __('t_ingame.options.msg_settings_saved'));
    }
}
