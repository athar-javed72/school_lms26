<?php

$targets = [
    'SubsetRuleChecker.php',
    'PermissionResolver.php',
    'OtpController.php',
    'AuthenticateUser.php',
    'LogOtpDelivery.php',
    'ResetRoleToTemplate.php',
    'RevokeRole.php',
    'DeactivateUser.php',
    'UpdateRolePermissions.php',
    'EffectivePermissionsQuery.php',
    'NotifyNewDeviceLogin.php',
    'RevokePermissionOverride.php',
    'SessionController.php',
    'TwoFactorChallengeController.php',
    'PermissionOverrideController.php',
];

$x = simplexml_load_file('._cov84/coverage-php-8.4.xml');

$visit = static function (SimpleXMLElement $node) use (&$visit, $targets): void {
    foreach ($node->file as $f) {
        $n = str_replace('\\', '/', (string) $f['name']);
        $base = basename($n);
        if (! in_array($base, $targets, true)) {
            continue;
        }
        $miss = [];
        foreach ($f->line as $l) {
            if ((string) $l['type'] === 'stmt' && (int) $l['count'] === 0) {
                $miss[] = (int) $l['num'];
            }
        }
        if ($miss !== []) {
            echo $base.' miss lines: '.implode(',', $miss).PHP_EOL;
        }
    }
    foreach ($node->package as $p) {
        $visit($p);
    }
};

$visit($x->project);
