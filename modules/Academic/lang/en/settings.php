<?php

declare(strict_types=1);

return [
    'session_defaults' => 'Session date defaults',
    'session_defaults_help' => 'Default start, end, admission window, promotion date, and working days per institution type and track (school Apr–Mar, college Sep–Aug, Cambridge Aug–Jul).',
    'section_capacity_mode' => 'Section capacity enforcement',
    'section_capacity_mode_help' => 'Choose whether enrollment beyond section capacity shows a warning or blocks enrollment.',
    'class_name_pattern' => 'Class name pattern',
    'class_name_pattern_help' => 'Pattern used when generating class names. Must include {level} and may include {group}.',
    'day' => 'Day',
    'month' => 'Month',
    'working_days' => 'Working days',
    'profiles' => [
        'school' => 'School',
        'college' => 'College',
        'school_and_college' => 'School and college',
        'cambridge' => 'Cambridge',
    ],
    'dates' => [
        'start' => 'Session start',
        'end' => 'Session end',
        'admission_open' => 'Admissions open',
        'admission_close' => 'Admissions close',
        'promotion' => 'Promotion date',
    ],
    'weekdays' => [
        'mon' => 'Monday',
        'tue' => 'Tuesday',
        'wed' => 'Wednesday',
        'thu' => 'Thursday',
        'fri' => 'Friday',
        'sat' => 'Saturday',
        'sun' => 'Sunday',
    ],
    'months' => [
        1 => 'January',
        2 => 'February',
        3 => 'March',
        4 => 'April',
        5 => 'May',
        6 => 'June',
        7 => 'July',
        8 => 'August',
        9 => 'September',
        10 => 'October',
        11 => 'November',
        12 => 'December',
    ],
];
