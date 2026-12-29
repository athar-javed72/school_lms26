<?php

declare(strict_types=1);

namespace Modules\Academic\Providers;

use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Contracts\ClassDeactivationCheckRegistry;
use Modules\Academic\Contracts\ClassSubjectRemovalCheckRegistry;
use Modules\Academic\Contracts\CurrentSessionResolver;
use Modules\Academic\Contracts\SectionEnrollmentCounter;
use Modules\Academic\Contracts\SessionCloseCheckRegistry;
use Modules\Academic\Contracts\SessionCopyStepRegistry;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Contributions\ClassesAndSectionsCopyStep;
use Modules\Academic\Contributions\ClassSubjectsCopyStep;
use Modules\Academic\Definitions\Navigation;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\EducationLevelProgression;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeachingGroup;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Academic\Services\ClassDeactivationCheckRegistryService;
use Modules\Academic\Services\ClassNameGenerator;
use Modules\Academic\Services\ClassSubjectRemovalCheckRegistryService;
use Modules\Academic\Services\CurrentAcademicSessionService;
use Modules\Academic\Services\EloquentAcademicClassUsage;
use Modules\Academic\Services\SessionCloseCheckRegistryService;
use Modules\Academic\Services\SessionCopyPreviewBuilder;
use Modules\Academic\Services\SessionCopyStepRegistryService;
use Modules\Academic\Services\SessionDefaultsResolver;
use Modules\Academic\Services\SessionEditabilityService;
use Modules\Academic\Services\SubjectComponentsValidator;
use Modules\Academic\Services\ZeroSectionEnrollmentCounter;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Support\Authorization\AssignedScopeRegistry;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Organization\Contracts\OnboardingSteps;

final class AcademicServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'academic';

    public function register(): void
    {
        $this->app->singleton(AcademicClassUsage::class, EloquentAcademicClassUsage::class);
        $this->app->singleton(ClassDeactivationCheckRegistry::class, ClassDeactivationCheckRegistryService::class);
        $this->app->singleton(ClassSubjectRemovalCheckRegistry::class, ClassSubjectRemovalCheckRegistryService::class);
        $this->app->singleton(SectionEnrollmentCounter::class, ZeroSectionEnrollmentCounter::class);
        $this->app->singleton(SessionCloseCheckRegistry::class, SessionCloseCheckRegistryService::class);
        $this->app->singleton(SessionCopyStepRegistry::class, SessionCopyStepRegistryService::class);
        $this->app->singleton(SessionStateGuard::class, SessionEditabilityService::class);
        $this->app->singleton(CurrentSessionResolver::class, CurrentAcademicSessionService::class);
        $this->app->singleton(SubjectComponentsValidator::class);
        $this->app->singleton(SessionDefaultsResolver::class);
        $this->app->singleton(AcademicCompatibilityValidator::class);
        $this->app->singleton(ClassNameGenerator::class);
        $this->app->singleton(SessionCopyPreviewBuilder::class);
    }

    protected function routeFiles(): array
    {
        return ['app'];
    }

    protected function morphMap(): array
    {
        return [
            'academic_session' => AcademicSession::class,
            'academic_class' => AcademicClass::class,
            'class_subject' => ClassSubject::class,
            'education_level' => EducationLevel::class,
            'education_level_progression' => EducationLevelProgression::class,
            'section' => Section::class,
            'study_group' => StudyGroup::class,
            'study_group_level' => StudyGroupLevel::class,
            'study_group_elective_bucket' => StudyGroupElectiveBucket::class,
            'study_group_subject' => StudyGroupSubject::class,
            'subject' => Subject::class,
            'teaching_group' => TeachingGroup::class,
        ];
    }

    protected function contributions(): void
    {
        $this->app->make(NavigationRegistry::class)->addMany(Navigation::items());

        // DEC-246: Academic session copy steps (order: classes & sections, then class subjects).
        $copySteps = $this->app->make(SessionCopyStepRegistry::class);
        $copySteps->register($this->app->make(ClassesAndSectionsCopyStep::class));
        $copySteps->register($this->app->make(ClassSubjectsCopyStep::class));

        // Owner Decision L: Onboarding step registered after shifts (sort 40).
        $this->app->make(OnboardingSteps::class)->register(
            'academic_defaults',
            'academic::screens.onboarding.step_label',
            'app.academic.onboarding.show',
            50,
        );

        // DEC-340: institution-scope view resolution for assigned/own staff roles.
        $assignedScopes = $this->app->make(AssignedScopeRegistry::class);
        $assignedScopes->allowInstitutionView('academic.session.view');
        $assignedScopes->allowInstitutionView('academic.education_level.view');
        $assignedScopes->allowInstitutionView('academic.study_group.view');
        $assignedScopes->allowInstitutionView('academic.subject.view');

        // Owner Decision I: branch-owned view keys show rows of the user's own branches
        // until P05.1 adds teaching-assignment resolvers; assigned write keys stay closed.
        $assignedScopes->allowBranchView('academic.class.view');
        $assignedScopes->allowBranchView('academic.section.view');
        $assignedScopes->allowBranchView('academic.class_subject.view');
        $assignedScopes->allowBranchView('academic.teaching_group.view');
    }
}
