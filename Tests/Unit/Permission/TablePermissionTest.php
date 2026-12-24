<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Unit\Permission;

use Ayacoo\Quickselection\Permission\TablePermission;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TablePermissionTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{user: ?string, groups: list<?string>, expected: list<string>}>
     */
    public static function enabledTablesDataProvider(): iterable
    {
        yield 'content elements without any configuration' => [
            'user' => null,
            'groups' => [],
            'expected' => ['tt_content'],
        ];
        yield 'empty fields' => [
            'user' => '',
            'groups' => ['', null],
            'expected' => ['tt_content'],
        ];
        yield 'tables of the user' => [
            'user' => 'pages,sys_category',
            'groups' => [],
            'expected' => ['tt_content', 'pages', 'sys_category'],
        ];
        yield 'tables of all groups' => [
            'user' => null,
            'groups' => ['pages', 'sys_category'],
            'expected' => ['tt_content', 'pages', 'sys_category'],
        ];
        yield 'user and groups are merged without duplicates' => [
            'user' => 'pages, tt_content',
            'groups' => ['pages,,sys_category', 'sys_category'],
            'expected' => ['tt_content', 'pages', 'sys_category'],
        ];
    }

    /**
     * @param list<?string> $groups
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('enabledTablesDataProvider')]
    public function getEnabledTablesMergesUserAndGroups(?string $user, array $groups, array $expected): void
    {
        self::assertSame($expected, (new TablePermission())->getEnabledTables($this->createBackendUser($user, $groups)));
    }

    #[Test]
    public function isEnabledOnlyForEnabledTables(): void
    {
        $backendUser = $this->createBackendUser('pages', []);
        $subject = new TablePermission();

        self::assertTrue($subject->isEnabled($backendUser, 'tt_content'));
        self::assertTrue($subject->isEnabled($backendUser, 'pages'));
        self::assertFalse($subject->isEnabled($backendUser, 'sys_category'));
        self::assertFalse($subject->isEnabled($backendUser, ''));
    }

    /**
     * @param list<?string> $groups
     */
    private function createBackendUser(?string $user, array $groups): BackendUserAuthentication
    {
        $backendUser = $this->createStub(BackendUserAuthentication::class);
        $backendUser->user = ['uid' => 1] + ($user === null ? [] : [TablePermission::FIELD => $user]);
        $backendUser->userGroups = [];
        foreach ($groups as $index => $tables) {
            $backendUser->userGroups[$index + 1] = ['uid' => $index + 1, TablePermission::FIELD => $tables];
        }
        return $backendUser;
    }
}
