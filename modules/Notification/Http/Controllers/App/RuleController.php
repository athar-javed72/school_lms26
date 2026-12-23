<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Modules\Notification\Actions\UpdateNotificationRule;
use Modules\Notification\Http\Requests\UpdateNotificationRuleRequest;
use Modules\Notification\Models\NotificationRule;
use Modules\Notification\Services\RuleCatalog;

/**
 * SCR-NTF-005: effective rule per event (organization override or registry default, DEC-244).
 */
final class RuleController extends Controller
{
    public function index(Request $request, RuleCatalog $catalog, UpdateNotificationRule $action): View
    {
        $this->authorize('viewAny', NotificationRule::class);

        $rows = $catalog->rows();
        $groups = [];

        foreach ($catalog->definitions() as $key => $definition) {
            $row = $rows[$key] ?? null;
            $rule = $catalog->effective($definition, $row);

            $groups[$definition->module][$key] = [
                'definition' => $definition,
                'rule' => $rule,
                'selected_resolvers' => $catalog->resolverKeys($rule['resolvers']),
                'candidate_resolvers' => $action->candidateKeys($definition->recipientResolverKeys, $row->recipient_resolvers ?? []),
                'channels' => $catalog->templatedChannels($definition),
            ];
        }

        return view('notification::app.rules.index', [
            'groups' => $groups,
            'canUpdate' => $request->user()?->can('update', NotificationRule::class) ?? false,
        ]);
    }

    public function update(UpdateNotificationRuleRequest $request, string $event, UpdateNotificationRule $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute(
                actor: $actor,
                eventKey: $event,
                enabled: $request->boolean('is_enabled'),
                channels: $request->channels(),
                resolverKeys: $request->recipients(),
                quietHoursExempt: $request->boolean('quiet_hours_exempt'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->to(route('app.notification.rules.index').'#rule-'.str_replace('.', '-', $event))
            ->with('toast', __('notification::screens.rules.saved'));
    }
}
