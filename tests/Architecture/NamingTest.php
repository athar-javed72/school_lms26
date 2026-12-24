<?php

declare(strict_types=1);

it('enforces naming and structural rules for Actions, Enums, Events, and Policies', function (): void {
    /** @var array<string, array{folder: string}> $manifest */
    $manifest = config('modules');
    $violations = [];

    $pastTensePattern = '/(?:ed|Sent|Paid|Held|Withdrawn|StruckOff|Taken|Written|Frozen|Split|Set|Read|Reset|Met|Run|Issued|Lost|Found|Drawn|Chosen|Ready)$/';

    foreach ($manifest as $meta) {
        $moduleDir = base_path('modules'.DIRECTORY_SEPARATOR.$meta['folder']);

        // Actions must be final
        $actionsDir = $moduleDir.DIRECTORY_SEPARATOR.'Actions';
        if (is_dir($actionsDir)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($actionsDir, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                /** @var SplFileInfo $file */
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $class = 'Modules\\'.$meta['folder'].'\\Actions\\'.pathinfo($file->getFilename(), PATHINFO_FILENAME);
                if (class_exists($class)) {
                    $ref = new ReflectionClass($class);
                    if (! $ref->isFinal()) {
                        $violations[] = "Action [{$class}] must be final.";
                    }
                }
            }
        }

        // Enums must be backed strings with snake_case values and label()
        $enumsDir = $moduleDir.DIRECTORY_SEPARATOR.'Enums';
        if (is_dir($enumsDir)) {
            foreach (new DirectoryIterator($enumsDir) as $file) {
                if ($file->isDot() || $file->getExtension() !== 'php') {
                    continue;
                }
                $enum = 'Modules\\'.$meta['folder'].'\\Enums\\'.pathinfo($file->getFilename(), PATHINFO_FILENAME);
                if (enum_exists($enum)) {
                    $ref = new ReflectionEnum($enum);
                    $backing = $ref->getBackingType();
                    if (! $ref->isBacked() || ! $backing instanceof ReflectionNamedType || $backing->getName() !== 'string') {
                        $violations[] = "Enum [{$enum}] must be backed by string.";
                    } else {
                        foreach ($ref->getCases() as $case) {
                            $value = (string) $case->getBackingValue();
                            if (preg_match('/^[a-z][a-z0-9_]*$/', $value) !== 1) {
                                $violations[] = "Enum case [{$enum}::{$case->getName()}] value [{$value}] must be snake_case.";
                            }
                        }
                    }

                    if (! $ref->hasMethod('label')) {
                        $violations[] = "Enum [{$enum}] must define a label() method.";
                    }
                }
            }
        }

        // Events must be past tense
        $eventsDir = $moduleDir.DIRECTORY_SEPARATOR.'Events';
        if (is_dir($eventsDir)) {
            foreach (new DirectoryIterator($eventsDir) as $file) {
                if ($file->isDot() || $file->getExtension() !== 'php') {
                    continue;
                }
                $name = pathinfo($file->getFilename(), PATHINFO_FILENAME);
                if (preg_match($pastTensePattern, $name) !== 1) {
                    $violations[] = "Event [{$meta['folder']}\\Events\\{$name}] must be named in past tense.";
                }
            }
        }

        // Policies must match a model in the same module
        $policiesDir = $moduleDir.DIRECTORY_SEPARATOR.'Policies';
        if (is_dir($policiesDir)) {
            foreach (new DirectoryIterator($policiesDir) as $file) {
                if ($file->isDot() || $file->getExtension() !== 'php') {
                    continue;
                }
                $policyName = pathinfo($file->getFilename(), PATHINFO_FILENAME);
                if (! str_ends_with($policyName, 'Policy')) {
                    $violations[] = "Policy [{$meta['folder']}\\Policies\\{$policyName}] must end with Policy.";

                    continue;
                }
                $modelName = substr($policyName, 0, -strlen('Policy'));
                $modelClass = 'Modules\\'.$meta['folder'].'\\Models\\'.$modelName;
                if (! class_exists($modelClass)) {
                    $violations[] = "Policy [{$policyName}] has no matching model [{$modelClass}].";
                }
            }
        }
    }

    expect($violations)->toBe([]);
});
