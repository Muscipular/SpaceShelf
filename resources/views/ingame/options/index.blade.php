@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success">
            {{ session('status') }}
        </div>
    @endif


    @if (session('error') || $errors->any())
        <div class="alert alert-danger">
            {{ session('error') ?? $errors->first() }}
        </div>
    @endif
    @php
        $user = $player->getUser();
    @endphp
    <form method="post" id="change-password" action="{{ route('options.password') }}">
        @csrf
    </form>
    <form method="post" id="change-vacation-mode" action="{{ route('options.vacation') }}">
        @csrf
        <input type="hidden" name="vacation_mode" value="{{ $player->isInVacationMode() ? '0' : '1' }}">
    </form>
    <div id="preferencescomponent" class="maincontent">
        <div id="preferences">
            <div id="inhalt">
                <div id="planet">
                    <h2>{{ __('t_ingame.options.page_title') }} - {!! $username !!}</h2>
                </div>
                <div class="c-left"></div>
                <div class="c-right"></div>

                <div id="content" style="color:#fff;">
                    <div class="sectioncontent">
                        <div class="contentzs ui-tabs ui-widget ui-widget-content ui-corner-all" id="preferencesTabs">
                            <div class="tabwrapper">
                                <ul class="tabsbelow ui-tabs-nav ui-helper-reset ui-helper-clearfix ui-widget-header ui-corner-all" id="tabs-pref" role="tablist">
                                    <li class="ui-state-default ui-corner-top ui-tabs-active ui-state-active" role="tab" tabindex="0" aria-controls="one" aria-labelledby="tabUserdata" aria-selected="true" aria-expanded="true">
                                        <a href="#one" id="tabUserdata" class="ui-tabs-anchor" role="presentation" tabindex="-1">
                                            <span>{{ __('t_ingame.options.tab_userdata') }}</span>
                                        </a>
                                    </li>
                                    <li class="ui-state-default ui-corner-top" role="tab" tabindex="-1" aria-controls="two" aria-labelledby="tabGeneral" aria-selected="false" aria-expanded="false">
                                        <a href="#two" id="tabGeneral" class="ui-tabs-anchor" role="presentation" tabindex="-1">
                                            <span>{{ __('t_ingame.options.tab_general') }}</span>
                                        </a>
                                    </li>
                                    <li class="ui-state-default ui-corner-top" role="tab" tabindex="-1" aria-controls="three" aria-labelledby="tabRepresentation" aria-selected="false" aria-expanded="false">
                                        <a href="#three" id="tabRepresentation" class="ui-tabs-anchor" role="presentation" tabindex="-1">
                                            <span>{{ __('t_ingame.options.tab_display') }}</span>
                                        </a>
                                    </li>
                                    <li class="ui-state-default ui-corner-top" role="tab" tabindex="-1" aria-controls="four" aria-labelledby="tabExtended" aria-selected="false" aria-expanded="false">
                                        <a href="#four" id="tabExtended" class="ui-tabs-anchor" role="presentation" tabindex="-1">
                                            <span>{{ __('t_ingame.options.tab_extended') }}</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>

                            <form autocomplete="off" method="post" id="prefs" action="{{ route('options.save') }}">
                                {{ csrf_field() }}
                                <div class="content">

                                    <div id="one" class="wrap ui-tabs-panel ui-widget-content ui-corner-bottom" aria-labelledby="tabUserdata" role="tabpanel" aria-hidden="false" style="display: block;">
                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="playername">{{ __('t_ingame.options.section_playername') }}</label>
                                        </div>
                                        <div class="group bborder" style="display: block;">
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.your_player_name') }}</label>
                                                <div class="thefield">{!! $username !!}</div>
                                            </div>
                                            @if ($canUpdateUsername)
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy" for="db_character">{{ __('t_ingame.options.new_player_name') }}</label>
                                                <div class="thefield">

                                                    <input class="textInput w200" type="text" minlength="3" maxlength="20" value="{{ old('new_username_username') }}" size="30" id="db_character" name="new_username_username">
                                                </div>
                                            </div>
                                            @endif
                                            <div class="fieldwrapper">
                                                <p>{{ __('t_ingame.options.username_change_once_week') }}
                                                {{ __('t_ingame.options.username_change_hint') }}</p>
                                            </div>
                                        </div>

                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="userpassword">
                                                {{ __('t_ingame.options.section_password') }}
                                            </label>
                                        </div>
                                        <div class="group bborder" style="display: none;">
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy" for="db_password">{{ __('t_ingame.options.old_password') }}</label>
                                                <div class="thefield">
                                                    <input class="textInput w200" type="password" size="20" name="db_password" id="db_password" maxlength="128" autocomplete="current-password" form="change-password" required>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy" for="newpass1">{{ __('t_ingame.options.new_password') }}</label>
                                                <div class="thefield">
                                                    <input class="textInput w200" type="password" minlength="4" maxlength="128" size="20" name="newpass1" id="newpass1" autocomplete="new-password" form="change-password" required>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy" for="newpass2">{{ __('t_ingame.options.repeat_password') }}</label>
                                                <div class="thefield">
                                                    <input class="textInput w200" type="password" maxlength="128" size="20" name="newpass2" id="newpass2" autocomplete="new-password" form="change-password" required>
                                                </div>
                                            </div>
                                            <div class="pw_check">
                                                <p>{{ __('t_ingame.options.password_check') }}</p>
                                                <div class="password-meter">
                                                    <span class="password">{{ __('t_ingame.options.password_strength_low') }}</span><span class="password">{{ __('t_ingame.options.password_strength_medium') }}</span><span class="password">{{ __('t_ingame.options.password_strength_high') }}</span>
                                                </div>
                                                <div id="password-meter">
                                                    <span class="password weak"></span>
                                                    <span class="password medium"></span>
                                                    <span class="password best"></span>
                                                </div>
                                                <div class="pw_arrow">
                                                    <span id="password-meter-rating-low" class="password arrow"></span>
                                                    <span id="password-meter-rating-medium" class="password"></span>
                                                    <span id="password-meter-rating-high" class="password"></span>
                                                </div>
                                            </div>
                                            <div class="password_prop">
                                                <p>{{ __('t_ingame.options.password_properties_title') }}</p>
                                                <ul>
                                                    <li id="password-meter-status-length">{{ __('t_ingame.options.password_min_max') }}
                                                        <img src="/img/icons/b1c7ef5b1164eba44e55b7f6d25d35.gif" class="status-checked" style="visibility: hidden;"></li>
                                                    <li id="password-meter-status-mixed-case">{{ __('t_ingame.options.password_mixed_case') }}
                                                        <img src="/img/icons/b1c7ef5b1164eba44e55b7f6d25d35.gif" class="status-checked" style="visibility: hidden;"></li>
                                                    <li id="password-meter-status-special-chars">{{ __('t_ingame.options.password_special_chars') }}
                                                        <img src="/img/icons/b1c7ef5b1164eba44e55b7f6d25d35.gif" class="status-checked" style="visibility: hidden;"></li>
                                                    <li id="password-meter-status-numbers">{{ __('t_ingame.options.password_numbers') }}
                                                        <img src="/img/icons/b1c7ef5b1164eba44e55b7f6d25d35.gif" class="status-checked" style="visibility: hidden;"></li>
                                                </ul>
                                            </div>

                                            <div class="fieldwrapper">
                                                <p>{!! __('t_ingame.options.password_length_hint') !!}</p>
                                            </div>
                                            <div class="fieldwrapper textCenter">
                                                <button type="submit" class="btn_blue" form="change-password">{{ __('t_ingame.options.section_password') }}</button>
                                            </div>
                                        </div>

                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="usermail">{{ __('t_ingame.options.section_email') }}</label>
                                        </div>
                                        <div class="group bborder" style="display: none;">
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy" style="padding-top: 1px;">{{ __('t_ingame.options.current_email') }}</label>
                                                <div class="styled">{{ $current_email }}</div>
                                            </div>

                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.new_email') }}</label>
                                                <div class="thefield">
                                                    <input class="textInput w200" type="email" disabled>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.new_email_confirm') }}</label>
                                                <div class="thefield">
                                                    <input class="textInput w200" type="email" disabled>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.enter_password_confirm') }}</label>
                                                <div class="thefield">
                                                    <input class="textInput w200" type="password" disabled>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <button type="button" class="btn_blue" disabled>{{ __('t_ingame.options.send_validation_link') }}</button>
                                                <span>{{ __('options.unavailable') }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div id="two" class="wrap ui-tabs-panel ui-widget-content ui-corner-bottom" aria-labelledby="tabGeneral" role="tabpanel" aria-hidden="true" style="display: none;">
                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="espionageprobes">
                                                {{ __('t_ingame.options.section_spy_probes') }}
                                            </label>
                                        </div>
                                        <div class="group bborder" style="display: block;">
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy" for="espionage-probes-amount">{{ __('t_ingame.options.spy_probes_amount') }}</label>
                                                <div class="thefield">
                                                    <input type="text" inputmode="numeric" pattern="[0-9]{1,4}" class="textInput w50 textCenter textBeefy" value="{{ old('espionage_probes_amount', $espionage_probes_amount ?? '') }}" size="4" maxlength="4" name="espionage_probes_amount" id="espionage-probes-amount">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="chat">
                                                {{ __('t_ingame.options.section_chat') }}
                                            </label>
                                        </div>
                                        <div class="group bborder" style="display: none;">
                                            <div class="fieldwrapper">
                                                @include('ingame.options.checkbox', ['field' => 'disable_chat_bar', 'label' => 'disable_chat_bar', 'checked' => $user->hide_chat_bar])
                                            </div>
                                        </div>

                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="warnings">
                                                {{ __('t_ingame.options.section_warnings') }}
                                            </label>
                                        </div>
                                        <div class="group bborder" style="display: none;">
                                            <div class="fieldwrapper">
                                                @include('ingame.options.checkbox', ['field' => 'disable_outlaw_warning', 'label' => 'disable_outlaw_warning', 'checked' => $user->hide_outlaw_warning])
                                            </div>
                                        </div>
                                    </div>

                                    <div id="three" class="wrap ui-tabs-panel ui-widget-content ui-corner-bottom" aria-labelledby="tabRepresentation" role="tabpanel" aria-hidden="true" style="display: none;">
                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="general">{{ __('t_ingame.options.section_general_display') }}</label>
                                        </div>
                                        <div class="group bborder" style="display: block;">
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.show_mobile_version') }}</label>
                                                <div class="thefield">
                                                    <input type="checkbox" disabled aria-label="{{ __('t_ingame.options.show_mobile_version') }}">
                                                    <span>{{ __('options.unavailable') }}</span>
                                                </div>
                                            </div>

                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.show_alt_dropdowns') }}</label>
                                                <div class="thefield">
                                                    <input type="checkbox" disabled aria-label="{{ __('t_ingame.options.show_alt_dropdowns') }}">
                                                    <span>{{ __('options.unavailable') }}</span>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.activate_autofocus') }}</label>
                                                <div class="thefield">
                                                    <input type="checkbox" disabled aria-label="{{ __('t_ingame.options.activate_autofocus') }}">
                                                    <span>{{ __('options.unavailable') }}</span>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy" for="events-show">{{ __('t_ingame.options.always_show_events') }}</label>
                                                <div class="thefield">
                                                    <select id="events-show" name="eventsShow" class="w200">
                                                        <option value="1" @selected((int) old('eventsShow', $user->fleet_event_display ?? 2) === 1)>
                                                            {{ __('t_ingame.options.events_hide') }}
                                                        </option>
                                                        <option value="2" @selected((int) old('eventsShow', $user->fleet_event_display ?? 2) === 2)>
                                                            {{ __('t_ingame.options.events_above') }}
                                                        </option>
                                                        <option value="3" @selected((int) old('eventsShow', $user->fleet_event_display ?? 2) === 3)>
                                                            {{ __('t_ingame.options.events_below') }}
                                                        </option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="planets">{{ __('t_ingame.options.section_planets') }}</label>
                                        </div>
                                        <div class="group bborder" style="display: none;">
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy" for="planet-sort">{{ __('t_ingame.options.sort_planets_by') }}</label>
                                                <div class="thefield">
                                                    <select id="planet-sort" name="settings_sort" class="w200">
                                                        <option value="0" @selected((int) old('settings_sort', $user->planet_sort) === 0)>
                                                            {{ __('t_ingame.options.sort_emergence') }}
                                                        </option>
                                                        <option value="1" @selected((int) old('settings_sort', $user->planet_sort) === 1)>
                                                            {{ __('t_ingame.options.sort_coordinates') }}
                                                        </option>
                                                        <option value="2" @selected((int) old('settings_sort', $user->planet_sort) === 2)>
                                                            {{ __('t_ingame.options.sort_alphabet') }}
                                                        </option>
                                                        <option value="3" @selected((int) old('settings_sort', $user->planet_sort) === 3)>
                                                            {{ __('t_ingame.options.sort_size') }}
                                                        </option>
                                                        <option value="4" @selected((int) old('settings_sort', $user->planet_sort) === 4)>
                                                            {{ __('t_ingame.options.sort_used_fields') }}
                                                        </option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy" for="planet-sort-order">{{ __('t_ingame.options.sort_sequence') }}</label>
                                                <div class="thefield">
                                                    <select id="planet-sort-order" name="settings_order" class="w200">
                                                        <option value="0" @selected((int) old('settings_order', $user->planet_sort_order) === 0)>
                                                            {{ __('t_ingame.options.sort_order_up') }}
                                                        </option>
                                                        <option value="1" @selected((int) old('settings_order', $user->planet_sort_order) === 1)>
                                                            {{ __('t_ingame.options.sort_order_down') }}
                                                        </option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="overview">{{ __('t_ingame.options.section_overview_display') }}</label>
                                        </div>
                                        <div class="group bborder" style="display: none;">
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.highlight_planet_info') }}</label>
                                                <div class="thefield">
                                                    <input type="checkbox" disabled aria-label="{{ __('t_ingame.options.highlight_planet_info') }}">
                                                    <span>{{ __('options.unavailable') }}</span>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.animated_detail_display') }}</label>
                                                <div class="thefield">
                                                    <input type="checkbox" disabled aria-label="{{ __('t_ingame.options.animated_detail_display') }}">
                                                    <span>{{ __('options.unavailable') }}</span>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.animated_overview') }}</label>
                                                <div class="thefield">
                                                    <input type="checkbox" disabled aria-label="{{ __('t_ingame.options.animated_overview') }}">
                                                    <span>{{ __('options.unavailable') }}</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="overlays">{{ __('t_ingame.options.section_overlays') }}</label>
                                        </div>
                                        <div class="group bborder" style="display: none;">
                                            <div class="fieldwrapper">
                                                <p>{{ __('t_ingame.options.overlays_hint') }}</p>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.popup_notes') }}</label>
                                                <div class="thefield">
                                                    <input type="checkbox" disabled aria-label="{{ __('t_ingame.options.popup_notes') }}">
                                                    <span>{{ __('options.unavailable') }}</span>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.popup_combat_reports') }}</label>
                                                <div class="thefield">
                                                    <input type="checkbox" disabled aria-label="{{ __('t_ingame.options.popup_combat_reports') }}">
                                                    <span>{{ __('options.unavailable') }}</span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="messages">{{ __('t_ingame.options.section_messages_display') }}</label>
                                        </div>
                                        <div class="group" style="display: none;">
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.hide_report_pictures') }}</label>
                                                <div class="thefield">
                                                    <input type="checkbox" disabled aria-label="{{ __('t_ingame.options.hide_report_pictures') }}">
                                                    <span>{{ __('options.unavailable') }}</span>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy" for="messages-per-page">{{ __('t_ingame.options.msgs_per_page') }}</label>
                                                <div class="thefield">
                                                    <select id="messages-per-page" name="msgResultsPerPage" class="w200">
                                                        @foreach ([10, 25, 50] as $pageSize)
                                                            <option value="{{ $pageSize }}" @selected((int) old('msgResultsPerPage', $user->messages_per_page ?? 10) === $pageSize)>{{ $pageSize }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="fieldwrapper">
                                                @include('ingame.options.checkbox', ['field' => 'auctioneerNotifications', 'label' => 'auctioneer_notifications', 'checked' => $user->auctioneer_notifications])
                                            </div>
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">{{ __('t_ingame.options.economy_notifications') }}</label>
                                                <div class="thefield">
                                                    <input type="checkbox" disabled aria-label="{{ __('t_ingame.options.economy_notifications') }}">
                                                    <span>{{ __('options.unavailable') }}</span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="galaxy">{{ __('t_ingame.options.section_galaxy_display') }}</label>
                                        </div>
                                        <div class="group bborder" style="display: none;">
                                            <div class="fieldwrapper">
                                                @include('ingame.options.checkbox', ['field' => 'showActivityMinutes', 'label' => 'detailed_activity', 'checked' => $user->show_galaxy_activity_minutes ?? true])
                                            </div>
                                            <div class="fieldwrapper">
                                                @include('ingame.options.checkbox', ['field' => 'preserveSystemOnPlanetChange', 'label' => 'preserve_galaxy_system', 'checked' => $user->preserve_galaxy_system])
                                            </div>
                                        </div>
                                    </div>

                                    <div id="four" class="wrap ui-tabs-panel ui-widget-content ui-corner-bottom" aria-labelledby="tabExtended" role="tabpanel" aria-hidden="true" style="display: none;">
                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="vacationmode">{{ __('t_ingame.options.section_vacation') }}</label>
                                        </div>
                                        <div class="group bborder" style="">
                                            <div class="fieldwrapper" id="techinfo">
                                                @if($player->isInVacationMode())
                                                <p style="color: #ffcc00; font-weight: bold;">{{ __('t_ingame.options.vacation_active') }}</p>
                                                @if($player->getVacationModeUntil())
                                                    <p>{{ __('t_ingame.options.vacation_can_deactivate_after') }} {{ $player->getVacationModeUntil()->format('Y-m-d H:i:s') }}</p>
                                                @endif
                                                <br>
                                                @elseif(!$player->canActivateVacationMode())
                                                <p style="color: #ff0000;">{{ __('t_ingame.options.vacation_cannot_activate') }}</p>
                                                <br>
                                                @endif

                                                <p>{{ __('t_ingame.options.vacation_description_1') }}</p>
                                                <br>
                                                <p>{{ __('t_ingame.options.vacation_description_2') }}</p>
                                                <br>
                                                <p>{{ __('t_ingame.options.vacation_description_3') }}</p>
                                                <br>
                                            </div>
                                            <div class="fieldwrapper center">
                                                <div class="tooltip" style="cursor: default;" data-tooltip-title="{{ __('t_ingame.options.vacation_tooltip_min_days') }}">
                                                    <button type="submit" form="change-vacation-mode" class="ui-button ui-corner-all ui-widget"
                                                            @disabled($player->isInVacationMode() ? !$player->canDeactivateVacationMode() : !$player->canActivateVacationMode())>
                                                        @if($player->isInVacationMode())
                                                            {{ __('t_ingame.options.vacation_deactivate_btn') }}
                                                        @else
                                                            {{ __('t_ingame.options.vacation_activate_btn') }}
                                                        @endif
                                                    </button>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="category fieldwrapper alt bar">
                                            <label class="styled textBeefy" data-element="account">
                                                {{ __('t_ingame.options.section_account') }}
                                            </label>
                                        </div>
                                        <div class="group bborder" style="display: none;">
                                            <div class="fieldwrapper">
                                                <label class="styled textBeefy">
                                                    {{ __('t_ingame.options.delete_account') }}
                                                </label>
                                                <div class="thefield">
                                                    <input type="checkbox" disabled aria-label="{{ __('t_ingame.options.delete_account') }}">
                                                    <span>{{ __('options.unavailable') }}</span>
                                                </div>
                                            </div>

                                        </div>
                                    </div>
                                    <div class="textCenter">
                                        <input type="submit" class="btn_blue" value="{{ __('t_ingame.options.use_settings') }}">
                                    </div>
                                </div>
                                <div class="footer"></div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <script type="text/javascript">
        $(document).ready(function () {
            const $form = $('#prefs');

            $form.find('.wrap').each(function () {
                $(this).children('.group').hide().first().show();
            });
            $('#preferencesTabs').tabs({ heightStyle: 'content' });

            $form.find('.wrap > .bar').on('click', function () {
                const $group = $(this).next('.group');
                $group.siblings('.group:visible').slideUp('fast');
                $group.filter(':hidden').slideDown('fast');
            }).hover(function () {
                $(this).addClass('bar-hover');
            }, function () {
                $(this).removeClass('bar-hover');
            });

            $('#newpass1').on('input', function () {
                const value = this.value;
                const checks = {
                    length: value.length >= this.minLength && value.length <= this.maxLength,
                    'mixed-case': /[a-z]/.test(value) && /[A-Z]/.test(value),
                    'special-chars': /[^A-Za-z\d]/.test(value),
                    numbers: /\d/.test(value)
                };
                Object.keys(checks).forEach(function (name) {
                    $('#password-meter-status-' + name + ' img').css('visibility', checks[name] ? 'visible' : 'hidden');
                });
                const rating = Math.floor(Object.values(checks).filter(Boolean).length / 2);
                ['low', 'medium', 'high'].forEach(function (name, index) {
                    $('#password-meter-rating-' + name).toggleClass('arrow', index === rating);
                });
            });

            $form.on('submit', function (event) {
                const name = this.elements.new_username_username?.value.trim();
                if (name) {
                    event.preventDefault();
                    errorBoxDecision(
                        @json(__('t_ingame.options.js_change_name_title')),
                        @json(__('t_ingame.options.js_change_name_question')).replace('%newName%', () => $('<span>').text(name).html()),
                        LocalizationStrings.yes,
                        LocalizationStrings.no,
                        () => this.submit()
                    );
                }
            });

            $('#change-vacation-mode').on('submit', function (event) {
                if (this.elements.vacation_mode.value === '1') {
                    event.preventDefault();
                    errorBoxDecision(
                        LocalizationStrings.attention,
                        @json(__('t_ingame.options.js_vacation_question')),
                        LocalizationStrings.yes,
                        LocalizationStrings.no,
                        () => this.submit()
                    );
                }
            });

            @if (session('success'))
                fadeBox(@json(session('success')), false);
            @endif

        });
    </script>
@endsection
