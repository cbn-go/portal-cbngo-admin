<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\AppModule;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ModuleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $gate = Gate::forUser($user);

        $modules = [];

        foreach (AppModule::cases() as $module) {
            if ($gate->allows($module->ability())) {
                $modules[] = $module->toApiArray($user);
            }
        }

        return response()->json([
            'modules' => $modules,
        ]);
    }

    public function show(Request $request, AppModule $module): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        Gate::forUser($user)->authorize($module->ability());

        return response()->json([
            'module' => $module->toApiArray($user),
        ]);
    }
}
