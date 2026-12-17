<?php

namespace OGame\Http\Controllers;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use OGame\Enums\CharacterClass;
use OGame\Services\CharacterClassService;

class CharacterClassController extends OGameController
{
    /**
     * CharacterClassController constructor.
     *
     * @param CharacterClassService $characterClassService
     */
    public function __construct(
        private CharacterClassService $characterClassService
    ) {
    }

    /**
     * Shows the character class selection page
     *
     * @return View
     */
    public function index(): View
    {
        $this->setBodyId('characterclassselection');

        $user = Auth::user();
        if ($user === null) {
            abort(403);
        }

        $currentClass = $this->characterClassService->getCharacterClass($user);
        $state = $this->characterClassService->state($user);
        $changeCost = $state['cost'];

        // Get all character classes
        $classes = [
            CharacterClass::COLLECTOR,
            CharacterClass::GENERAL,
            CharacterClass::DISCOVERER,
        ];

        return view('ingame.characterclass.index', [
            'currentClass' => $currentClass,
            'changeCost' => $changeCost,
            'revision' => $state['revision'],
            'classes' => $classes,
            'darkMatter' => $user->dark_matter,
            'isFreeSelection' => $changeCost === 0,
        ]);
    }

    /**
     * Select a character class
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function selectClass(Request $request): JsonResponse
    {
        $request->validate([
            'characterClassId' => 'required|integer|in:1,2,3',
        ]);

        $user = Auth::user();
        if ($user === null) {
            return response()->json([
                'status' => 'error',
                'message' => __('Not authenticated'),
            ], 401);
        }

        $classId = (int)$request->input('characterClassId');
        $newClass = CharacterClass::from($classId);

        if (!is_string($request->input('revision'))) {
            return response()->json(['status' => 'error', 'message' => __('nc.changed')], 409);
        }
        try {
            // Check if user can afford the change
            if (!$this->characterClassService->canChangeClass($user, $newClass)) {
                return response()->json([
                    'status' => 'error',
                    'message' => __('Not enough Dark Matter to change class'),
                    'lackingDM' => true,
                ], 400);
            }

            // Select the class
            $this->characterClassService->selectClass($user, $newClass, $request->input('revision'));

            return response()->json([
                'status' => 'success',
                'message' => 'Character class selected successfully',
                'newClass' => $newClass->getName(),
            ]);
        } catch (DomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => __($e->getMessage()),
            ], 400);
        }
    }

    /**
     * Deselect current character class
     *
     * @return JsonResponse
     */
    public function deselectClass(Request $request): JsonResponse
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json([
                'status' => 'error',
                'message' => __('Not authenticated'),
            ], 401);
        }

        if (!is_string($request->input('revision'))) {
            return response()->json(['status' => 'error', 'message' => __('nc.changed')], 409);
        }
        try {
            $this->characterClassService->deselectClass($user, $request->input('revision'));

            return response()->json([
                'status' => 'success',
                'message' => 'Character class deactivated successfully',
            ]);
        } catch (DomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => __($e->getMessage()),
            ], 400);
        }
    }
}
