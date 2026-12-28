<?php

declare(strict_types=1);

namespace Modules\Academic\Providers;

use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Contracts\SessionCloseCheckRegistry;
use Modules\Academic\Definitions\Navigation;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\EducationLevelProgression;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\NullAcademicClassUsage;
use Modules\Academic\Services\SessionCloseCheckRegistryService;
use Modules\Academic\Services\SessionDefaultsResolver;
use Modules\Academic\Services\SubjectComponentsValidator;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Support\Authorization\AssignedScopeRegistry;
use Modules\Core\Support\ModuleServiceProvider;

final class AcademicServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'academic';

    public function register(): void
    {
        $this->app->singleton(AcademicClassUsage::class, NullAcademicClassUsage::class);
        $this->app->singleton(SessionCloseCheckRegistry::class, SessionCloseCheckRegistryService::class);
        $this->app->singleton(SubjectComponentsValidator::class);
        $this->app->singleton(SessionDefaultsResolver::class);
    }

    protected function routeFiles(): array
    {
        return ['app'];
    }

    protected function morphMap(): array
    {
        return [
            'academic_session' => AcademicSession::class,
            'education_level' => EducationLevel::class,
            'education_level_progression' => EducationLevelProgression::class,
            'study_group' => StudyGroup::class,
            'study_group_level' => StudyGroupLevel::class,
            'study_group_elective_bucket' => StudyGroupElectiveBucket::class,
            'study_group_subject' => StudyGroupSubject::class,
            'subject' => Subject::class,
        ];
    }

    protected function contributions(): void
    {
        $this->app->make(NavigationRegistry::class)->addMany(Navigation::items());

        // DEC-340: all staff view keys use institution-scope resolution for assigned/own roles
        // until P05.1 adds teaching assignments; write keys (e.g. hod on subjects) stay closed.
        $assignedScopes = $this->app->make(AssignedScopeRegistry::class);
        $assignedScopes->allowInstitutionView('academic.session.view');
        $assignedScopes->allowInstitutionView('academic.education_level.view');
        $assignedScopes->allowInstitutionView('academic.study_group.view');
        $assignedScopes->allowInstitutionView('academic.subject.view');
    }
}
