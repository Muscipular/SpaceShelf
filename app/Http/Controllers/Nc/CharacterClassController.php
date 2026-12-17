<?php

namespace OGame\Http\Controllers\Nc;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OGame\Enums\CharacterClass;
use OGame\Http\Controllers\Controller;
use OGame\Services\CharacterClassService;

class CharacterClassController extends Controller
{
    public function __construct(private CharacterClassService $classes)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $state = $this->classes->state($request->user());
        $state['classes'] = array_map(fn (CharacterClass $class) => [
            'id' => $class->value,
            'name' => __($class->getName()),
            'shipId' => $class->getClassShipId(),
            'ship' => $class->getClassShipName(),
            'bonuses' => $class->getBonuses(),
            'overload' => $class === CharacterClass::COLLECTOR,
        ], CharacterClass::cases());

        return response()->json(['data' => $state]);
    }

    public function select(Request $request): JsonResponse
    {
        $request->validate(['classId' => ['required', 'integer', 'in:1,2,3']]);
        return $this->change($request, CharacterClass::from($request->integer('classId')));
    }

    public function deselect(Request $request): JsonResponse
    {
        return $this->change($request, null);
    }

    private function change(Request $request, ?CharacterClass $target): JsonResponse
    {
        abort_unless(hash_equals((string)$request->session()->token(), (string)$request->header('X-CSRF-TOKEN')), 419, __('nc.sessionExpired'));
        $values = $request->validate(['revision' => ['required', 'string', 'size:64']]);
        try {
            if ($target) {
                $this->classes->selectClass($request->user(), $target, $values['revision']);
            } else {
                $this->classes->deselectClass($request->user(), $values['revision']);
            }
        } catch (DomainException $error) {
            abort($error->getMessage() === 'nc.changed' ? 409 : 422, __($error->getMessage()));
        }

        return $this->index($request);
    }
}
