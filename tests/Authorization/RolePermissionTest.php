
<?php

require_once __DIR__ . '/../../app/Enums/UserRole.php';

use App\Enums\UserRole;

$permissions = require __DIR__ . '/../../config/role_permissions.php';

$tests = [
    [UserRole::ADMIN, 'manage_users', true],
    [UserRole::ADMIN, 'manage_resources', true],
    [UserRole::GOVERNMENT, 'manage_shelters', true],
    [UserRole::NGO, 'manage_relief_activities', true],
    [UserRole::HOSPITAL, 'update_medical_status', true],
    [UserRole::VOLUNTEER, 'update_task_progress', true],
    [UserRole::AFFECTED_PERSON, 'create_request', true],
    [UserRole::VOLUNTEER, 'manage_users', false],
    [UserRole::HOSPITAL, 'manage_shelters', false],
    [UserRole::AFFECTED_PERSON, 'manage_resources', false],
];

$passed = 0;
$failed = 0;

foreach ($tests as [$role, $permission, $expected]) {
    $actual = in_array(
        $permission,
        $permissions[$role->value] ?? [],
        true
    );

    if ($actual === $expected) {
        $passed++;
        echo "PASS: {$role->value} - {$permission}\n";
    } else {
        $failed++;
        echo "FAIL: {$role->value} - {$permission}\n";
    }
}

echo "\nResults: {$passed} passed, {$failed} failed.\n";

exit($failed === 0 ? 0 : 1);
