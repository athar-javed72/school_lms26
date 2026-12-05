<?php

declare(strict_types=1);

namespace Modules\Organization\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Organization\Actions\SaveRoom;
use Modules\Organization\Enums\RoomType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;

final class RoomController extends Controller
{
    public function index(): View
    {
        Gate::authorize('organization.room.view');

        return view('organization::app.rooms.index', [
            'rooms' => Room::query()->orderBy('name')->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, SaveRoom $action): RedirectResponse
    {
        Gate::authorize('organization.room.create');
        $this->save($request, $action, null);

        return back()->with('toast', __('organization::screens.rooms.saved'));
    }

    public function update(Request $request, Room $room, SaveRoom $action): RedirectResponse
    {
        Gate::authorize('organization.room.update');
        $this->save($request, $action, $room);

        return back()->with('toast', __('organization::screens.rooms.saved'));
    }

    private function save(Request $request, SaveRoom $action, ?Room $room): void
    {
        $data = $request->validate([
            'branch_uuid' => ['required', 'string'],
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:20'],
            'type' => ['required', 'in:classroom,lab,library,hall,office'],
            'capacity' => ['required', 'integer', 'min:1', 'max:5000'],
            'floor' => ['nullable', 'string', 'max:20'],
        ]);

        $branch = Branch::query()->where('uuid', $data['branch_uuid'])->firstOrFail();

        $action->execute(
            room: $room,
            branch: $branch,
            name: $data['name'],
            code: $data['code'],
            type: RoomType::from($data['type']),
            capacity: (int) $data['capacity'],
            floor: $data['floor'] ?? null,
        );
    }
}
