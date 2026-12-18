<?php

namespace App\Modules\Wallboard\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Support\CheckFaviconResponse;
use App\Modules\Groups\Models\Group;
use App\Modules\Wallboard\Models\Wallboard;
use App\Modules\Wallboard\Services\WallboardAggregator;
use App\Modules\Wallboard\Support\HubRevision;
use App\Modules\Wallboard\Support\WallboardOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WallboardController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', Wallboard::class);

        return Inertia::render('wallboard/Manage', [
            'wallboards' => Wallboard::query()->with('group:id,name')->orderBy('name')->get()
                ->map(fn (Wallboard $w) => [
                    'id' => $w->id,
                    'name' => $w->name,
                    'group' => $w->group?->name,
                    'options' => WallboardOptions::resolve($w->options),
                    'has_url' => $w->secretToken() !== null,
                ]),
            'groups' => Group::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Wallboard::class);

        $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'group_id' => ['nullable', 'integer', 'exists:groups,id'],
        ]);

        $created = Wallboard::createWithToken([
            'name' => $request->string('name')->toString(),
            'group_id' => $request->filled('group_id') ? $request->integer('group_id') : null,
        ]);

        return back()->with('wallboard_url', route('wallboard.show', $created['token']));
    }

    public function update(Request $request, Wallboard $wallboard): RedirectResponse
    {
        $this->authorize('update', $wallboard);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'group_id' => ['sometimes', 'nullable', 'integer', 'exists:groups,id'],
            ...WallboardOptions::rules(),
        ]);

        if (array_key_exists('options', $data)) {
            $data['options'] = WallboardOptions::resolve([...WallboardOptions::resolve($wallboard->options), ...$data['options']]);
        }

        $wallboard->update($data);
        Cache::forget("wallboard:{$wallboard->id}");

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Wallboard updated.')]);

        return back();
    }

    /**
     * Ask every screen showing this wallboard to reload itself (picked up on its next 10 s poll).
     */
    public function refresh(Wallboard $wallboard): RedirectResponse
    {
        $this->authorize('refresh', $wallboard);

        $wallboard->forceFill(['reloaded_at' => now()])->save();
        Cache::forget("wallboard:{$wallboard->id}");

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Screens will reload within a few seconds.')]);

        return back();
    }

    /**
     * Show the screen URL again (admin only). Older wallboards never stored their token: they need "New URL" once.
     */
    public function reveal(Wallboard $wallboard): RedirectResponse
    {
        $this->authorize('reveal', $wallboard);

        $token = $wallboard->secretToken();

        if ($token === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This URL was never stored. Use “New URL” once: it can then be shown again.')]);

            return back();
        }

        return back()->with('wallboard_url', route('wallboard.show', $token));
    }

    public function destroy(Wallboard $wallboard): RedirectResponse
    {
        $this->authorize('delete', $wallboard);

        $wallboard->delete();

        return back();
    }

    public function regenerate(Wallboard $wallboard): RedirectResponse
    {
        $this->authorize('regenerate', $wallboard);

        $token = $wallboard->regenerateToken();
        Cache::forget("wallboard:{$wallboard->id}");

        return back()->with('wallboard_url', route('wallboard.show', $token));
    }

    /**
     * Public kiosk page, protected only by the unguessable token.
     */
    public function show(string $token): Response
    {
        $wallboard = Wallboard::findByToken($token) ?? abort(404);

        return Inertia::render('wallboard/Show', [
            'token' => $token,
            'name' => $wallboard->name,
            'hubRevision' => app(HubRevision::class)->current(),
            'reloadRev' => $wallboard->reloaded_at?->timestamp,
        ]);
    }

    public function data(string $token, WallboardAggregator $aggregator): JsonResponse
    {
        $wallboard = Wallboard::findByToken($token) ?? abort(404);

        return response()->json([
            ...$aggregator->payload($wallboard, $token),
            'hub_revision' => app(HubRevision::class)->current(),
            'reload_rev' => $wallboard->reloaded_at?->timestamp,
        ])->header('Cache-Control', 'no-store');
    }

    public function favicon(
        string $token,
        Check $check,
        WallboardAggregator $aggregator,
        CheckFaviconResponse $favicons,
    ): BinaryFileResponse {
        $wallboard = Wallboard::findByToken($token) ?? abort(404);

        $visible = $aggregator->visibleSites($wallboard);
        abort_unless($visible->contains('id', $check->id), 404);

        return $favicons->file($check, publicCache: true);
    }
}
