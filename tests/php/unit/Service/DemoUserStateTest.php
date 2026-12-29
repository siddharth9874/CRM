<?php

declare(strict_types=1);

use ChurchCRM\model\ChurchCRM\User;
use ChurchCRM\Service\DemoDataService;
use Propel\Runtime\Connection\ConnectionInterface;
use Tester\Assert;

require dirname(__DIR__, 2) . '/bootstrap.php';

final class RecordingDemoUser extends User
{
    public int $saveCount = 0;

    public function save(?ConnectionInterface $con = null): int
    {
        $this->saveCount++;

        return 1;
    }
}

$usersFixture = json_decode(
    (string) file_get_contents(dirname(__DIR__, 4) . '/src/admin/demo/users.json'),
    true,
    512,
    JSON_THROW_ON_ERROR,
);
$accountsByUserName = [];
foreach ($usersFixture['users'] as $account) {
    $accountsByUserName[$account['userName']] = $account;
}

$demoService = new DemoDataService();
$applyDemoUserState = new \ReflectionMethod(DemoDataService::class, 'applyDemoUserState');
$today = new DateTimeImmutable('2026-12-25 12:00:00');

// Simulate UserService::createUser() setting must-change-password on every new account.
$kevin = (new RecordingDemoUser())->setNeedPasswordChange(true);
$initialLastLogin = $kevin->getLastLogin()?->format('Y-m-d H:i:s');
$applyDemoUserState->invoke($demoService, $kevin, $accountsByUserName['kevin.thomas'], $today);
Assert::false((bool) $kevin->getNeedPasswordChange(), 'neverSignedIn clears must-change-password');
Assert::same($initialLastLogin, $kevin->getLastLogin()?->format('Y-m-d H:i:s'), 'neverSignedIn leaves Last Login unchanged');
Assert::same(0, (int) $kevin->getLoginCount(), 'neverSignedIn leaves login count at zero');
Assert::same(1, $kevin->saveCount, 'neverSignedIn persists the updated user');

$cynthia = (new RecordingDemoUser())->setNeedPasswordChange(true);
$applyDemoUserState->invoke($demoService, $cynthia, $accountsByUserName['cynthia.thompson'], $today);
Assert::true((bool) $cynthia->getNeedPasswordChange(), 'mustChangePassword keeps must-change-password');
Assert::notSame(null, $cynthia->getLastLogin());
Assert::same(29, (int) $cynthia->getLoginCount());
Assert::same(1, $cynthia->saveCount);

foreach (['matthew.johnson', 'steven.thompson', 'margaret.rodriguez', 'donna.jackson'] as $normalUserName) {
    $normalUser = (new RecordingDemoUser())->setNeedPasswordChange(true);
    $applyDemoUserState->invoke($demoService, $normalUser, $accountsByUserName[$normalUserName], $today);
    Assert::false((bool) $normalUser->getNeedPasswordChange(), "{$normalUserName} clears must-change-password");
    Assert::notSame(null, $normalUser->getLastLogin());
    Assert::true((int) $normalUser->getLoginCount() > 20);
    Assert::same(1, $normalUser->saveCount);
}

$stephanie = (new RecordingDemoUser())->setNeedPasswordChange(true);
$applyDemoUserState->invoke($demoService, $stephanie, $accountsByUserName['stephanie.scott'], $today);
Assert::false((bool) $stephanie->getNeedPasswordChange(), 'twoFactorRequired clears must-change-password');
Assert::true((bool) $stephanie->getTwoFactorAuthRequired(), 'twoFactorRequired enables 2FA requirement');
Assert::same(1, $stephanie->saveCount);
