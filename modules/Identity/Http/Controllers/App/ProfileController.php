<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Identity\Http\Requests\App\UpdateProfileRequest;
use Modules\Identity\Models\User;

final class ProfileController extends Controller
{
    public function show(): View
    {
        /** @var User $user */
        $user = auth()->user();

        return view('identity::app.profile.show', [
            'user' => $user,
            'urduFont' => session('preferred_urdu_font', 'nastaliq'),
            'portal' => 'app',
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();
        $data = $request->validated();

        $user->forceFill([
            'name' => $data['name'],
            'name_ur' => $data['name_ur'] ?? null,
            'locale' => $data['locale'],
        ])->save();

        if (isset($data['urdu_font']) && in_array($data['urdu_font'], ['nastaliq', 'naskh'], true)) {
            $request->session()->put('preferred_urdu_font', $data['urdu_font']);
        }

        app()->setLocale($user->locale);

        return back()->with('toast', __('identity::screens.profile.updated'));
    }
}
