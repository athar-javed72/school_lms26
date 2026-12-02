<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\View\View;
use Modules\Identity\Http\Requests\App\IndexTrustedDeviceRequest;

final class TrustedDeviceController extends Controller
{
    public function index(IndexTrustedDeviceRequest $request): View
    {
        return view('identity::app.trusted-devices.index', [
            'devices' => collect(),
        ]);
    }
}
