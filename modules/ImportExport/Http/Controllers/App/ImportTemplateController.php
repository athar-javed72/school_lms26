<?php

declare(strict_types=1);

namespace Modules\ImportExport\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Services\ImportRegistry;
use Modules\ImportExport\Services\TemplateBuilder;

final class ImportTemplateController extends Controller
{
    public function __invoke(
        Request $request,
        string $type,
        ImportRegistry $registry,
        TemplateBuilder $builder,
    ): Response {
        abort_unless($registry->has($type), 404);
        $this->authorize('create', [ImportJob::class, $type]);

        $locale = $request->query('locale') === 'ur' ? 'ur' : ($request->query('locale') === 'en' ? 'en' : app()->getLocale());
        $definition = $registry->get($type);
        $bytes = $builder->build($definition, $locale);
        $filename = $builder->filename($definition, $locale);

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
