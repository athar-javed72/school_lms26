<?php

declare(strict_types=1);

namespace Tests\Fixtures\Controllers;

use Illuminate\Http\Response;

final class FakeCashierSessionController
{
    public function index(): Response
    {
        return response('index');
    }

    public function store(): Response
    {
        return response('store');
    }

    public function show(string $cashierSession): Response
    {
        return response($cashierSession);
    }

    public function update(string $cashierSession): Response
    {
        return response($cashierSession);
    }
}
