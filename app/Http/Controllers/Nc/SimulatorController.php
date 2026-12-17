<?php

namespace OGame\Http\Controllers\Nc;

use Illuminate\Http\Request;
use OGame\Http\Controllers\Controller;
use OGame\Models\EspionageReport;
use OGame\Models\Planet;
use OGame\Services\AllianceClassService;
use OGame\Services\Nc\BattleSimulator;
use OGame\Services\Nc\FleetState;
use OGame\Enums\AllianceClass;

class SimulatorController extends Controller
{
    private function reports(Request $request)
    {
        // planet_user_id 是被侦察者。访问权限只来自收件人自己的间谍报告消息。
        return EspionageReport::query()
            ->join('messages as m', 'm.espionage_report_id', '=', 'espionage_reports.id')
            ->where('m.user_id', $request->user()->id)->where('m.key', 'espionage_report');
    }

    private function summary(EspionageReport $report): array
    {
        return [
            'id' => (int)$report->message_id, 'player' => $report->player_info['player_name'] ?? '',
            'time' => $report->created_at?->timestamp, 'type' => (int)$report->planet_type,
            'coordinates' => implode(':', [$report->planet_galaxy, $report->planet_system, $report->planet_position]),
        ];
    }

    public function index(Request $request, BattleSimulator $simulator): array
    {
        $user = $request->user();
        $planet = Planet::where('user_id', $user->id)->where('destroyed', 0)->find($request->integer('planet_id'));
        abort_unless($planet, 404, __('nc.planetUnavailable'));
        $tech = $user->tech()->first();
        $reports = $this->reports($request)->orderByDesc('m.id')->limit(100)->get([
            'm.id as message_id', 'espionage_reports.created_at', 'player_info',
            'planet_type', 'planet_galaxy', 'planet_system', 'planet_position',
        ]);
        return $simulator->catalog() + [
            'reports' => $reports->map($this->summary(...))->all(),
            'own' => [
                'ships' => collect(FleetState::SHIPS)->mapWithKeys(fn ($key) => [$key => (int)$planet->{$key}])->all(),
                'research' => collect(BattleSimulator::TECH)->mapWithKeys(fn ($key) => [$key => (int)($tech->{$key} ?? 0)])->all(),
                'classId' => (int)$user->character_class,
                'bonus' => (int)app(AllianceClassService::class)->is($user, AllianceClass::WARRIOR),
            ],
        ];
    }

    public function report(Request $request, int $message): array
    {
        $report = $this->reports($request)->where('m.id', $message)->first(['espionage_reports.*', 'm.id as message_id']);
        abort_unless($report, 404, __('nc.notFound'));
        return $this->summary($report) + [
            'classId' => isset($report->player_info['player_class']) ? (int)$report->player_info['player_class'] : null,
            'ships' => $report->ships, 'defense' => $report->defense,
            'research' => $report->research === null ? null : array_intersect_key($report->research, array_flip(BattleSimulator::TECH)),
            'resources' => $report->resources,
        ];
    }
}
