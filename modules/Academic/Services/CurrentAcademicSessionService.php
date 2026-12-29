<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Illuminate\Support\Facades\Session;
use Modules\Academic\Contracts\CurrentSessionResolver;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Institution;

/**
 * Owner Decision E: stores selected session per institution in the web session.
 * Default: active (national first in dual institutions) -> planning -> null.
 */
final class CurrentAcademicSessionService implements CurrentSessionResolver
{
    public const SESSION_KEY = 'academic.selected_sessions';

    public function defaultForInstitution(Institution $institution): ?AcademicSession
    {
        if (! Tenancy::current()->hasOrganization()) {
            return null;
        }

        $sessions = AcademicSession::query()
            ->where('institution_id', $institution->id)
            ->whereIn('status', [SessionStatus::Active->value, SessionStatus::Planning->value])
            ->get();

        if ($sessions->isEmpty()) {
            return null;
        }

        $sorted = $sessions->sortBy(static function (AcademicSession $session): string {
            $statusRank = $session->status === SessionStatus::Active ? 0 : 1;
            $trackRank = match ($session->track) {
                AcademicTrack::National => 0,
                AcademicTrack::Common => 1,
                AcademicTrack::Cambridge => 2,
            };

            return sprintf('%d-%d-%010d', $statusRank, $trackRank, $session->id);
        });

        /** @var AcademicSession|null $first */
        $first = $sorted->first();

        return $first;
    }

    public function currentForInstitution(Institution $institution): ?AcademicSession
    {
        if (! Tenancy::current()->hasOrganization()) {
            return null;
        }

        $selectedMap = $this->selectedMap();
        $selectedId = $selectedMap[(int) $institution->id] ?? null;

        if (is_int($selectedId) && $selectedId > 0) {
            /** @var AcademicSession|null $chosen */
            $chosen = AcademicSession::query()
                ->where('institution_id', $institution->id)
                ->whereKey($selectedId)
                ->first();

            if ($chosen instanceof AcademicSession) {
                return $chosen;
            }
        }

        return $this->defaultForInstitution($institution);
    }

    public function currentByInstitution(): array
    {
        if (! Tenancy::current()->hasOrganization()) {
            return [];
        }

        $result = [];
        $institutions = Institution::query()->where('is_active', true)->orderBy('name')->get();
        foreach ($institutions as $institution) {
            $result[(int) $institution->id] = $this->currentForInstitution($institution);
        }

        return $result;
    }

    public function isNonDefault(Institution $institution): bool
    {
        $current = $this->currentForInstitution($institution);
        $default = $this->defaultForInstitution($institution);

        if ($current === null) {
            return false;
        }

        return $default === null || (int) $current->id !== (int) $default->id;
    }

    public function selectForInstitution(Institution $institution, AcademicSession $session): void
    {
        if ((int) $session->institution_id !== (int) $institution->id) {
            return;
        }

        $default = $this->defaultForInstitution($institution);
        $map = $this->selectedMap();

        if ($default !== null && (int) $default->id === (int) $session->id) {
            unset($map[(int) $institution->id]);
        } else {
            $map[(int) $institution->id] = (int) $session->id;
        }

        Session::put(self::SESSION_KEY, $map);
    }

    public function clearForInstitution(Institution $institution): void
    {
        $map = $this->selectedMap();
        unset($map[(int) $institution->id]);
        Session::put(self::SESSION_KEY, $map);
    }

    /**
     * @return array<int, int>
     */
    private function selectedMap(): array
    {
        $raw = Session::get(self::SESSION_KEY, []);
        if (! is_array($raw)) {
            return [];
        }

        $map = [];
        foreach ($raw as $instId => $sessionId) {
            if (is_numeric($instId) && is_numeric($sessionId)) {
                $map[(int) $instId] = (int) $sessionId;
            }
        }

        return $map;
    }
}
