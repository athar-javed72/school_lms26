<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Actions\UpdateNumberingFormat;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\NumberingSequence;
use Modules\Core\Services\NumberingService;
use Modules\Core\Support\Registries\NumberingFormatRegistry;
use Modules\Core\Tenancy\Tenancy;

final class NumberingController extends Controller
{
    public function edit(NumberingFormatRegistry $registry, NumberingService $numbering): View
    {
        $this->authorize('update', NumberingSequence::class);
        $organizationId = Tenancy::current()->requireOrganization();

        $rows = [];
        foreach ($registry->all() as $key => $format) {
            $stored = NumberingSequence::query()
                ->where('sequence_key', $key)
                ->where('scope_type', 'organization')
                ->where('scope_id', $organizationId)
                ->first();
            $pattern = $stored === null ? $format->format : $stored->format;
            $next = $stored === null ? 1 : $stored->next_value;
            $rows[] = [
                'key' => $key,
                'format' => $pattern,
                'next' => $next,
                'preview' => $numbering->preview($pattern, $next, $format->padding),
            ];
        }

        return view('core::app.numbering.edit', ['rows' => $rows]);
    }

    public function update(Request $request, UpdateNumberingFormat $action, NumberingFormatRegistry $registry): RedirectResponse
    {
        $this->authorize('update', NumberingSequence::class);

        $data = $request->validate([
            'sequence_key' => ['required', 'string', 'max:80'],
            'format' => ['required', 'string', 'max:80'],
            'next_value' => ['nullable', 'integer', 'min:1'],
        ]);

        abort_unless($registry->has((string) $data['sequence_key']), 404);

        try {
            $action->execute(
                sequenceKey: (string) $data['sequence_key'],
                format: (string) $data['format'],
                nextValue: isset($data['next_value']) ? (int) $data['next_value'] : null,
                userId: (int) $request->user()?->getAuthIdentifier(),
            );
        } catch (DomainRuleViolation $exception) {
            return back()->withInput()->with('toast', $exception->translatedMessage());
        }

        return redirect()
            ->route('app.core.numbering.edit')
            ->with('toast', __('core::screens.numbering.saved'));
    }
}
