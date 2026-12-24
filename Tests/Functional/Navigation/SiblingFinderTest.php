<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Functional\Navigation;

use Ayacoo\Quickselection\Navigation\SiblingFinder;
use Ayacoo\Quickselection\Tests\Functional\AbstractQuickSelectionTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

final class SiblingFinderTest extends AbstractQuickSelectionTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    /**
     * @return iterable<string, array{currentUid: int, expected: list<int>}>
     */
    public static function siblingsDataProvider(): iterable
    {
        yield 'same column, ordered by sorting instead of uid' => [
            'currentUid' => 11,
            'expected' => [11, 15, 12, 14, 13],
        ];
        yield 'other column of the same page' => [
            'currentUid' => 16,
            'expected' => [16],
        ];
        yield 'other language' => [
            'currentUid' => 18,
            'expected' => [17, 18],
        ];
        yield 'other page' => [
            'currentUid' => 21,
            'expected' => [21],
        ];
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('siblingsDataProvider')]
    public function contentElementsOfTheSameColumnAndLanguageAreSiblings(int $currentUid, array $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $this->logIn(self::ADMIN);

        self::assertSame($expected, $this->findUids('tt_content', $currentUid));
    }

    #[Test]
    public function siblingsHaveHiddenStateAndRecordType(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $this->logIn(self::ADMIN);

        self::assertSame(
            [
                ['uid' => 11, 'hidden' => false, 'depth' => 0, 'recordType' => 'text'],
                ['uid' => 15, 'hidden' => false, 'depth' => 0, 'recordType' => 'textpic'],
                ['uid' => 12, 'hidden' => true, 'depth' => 0, 'recordType' => 'text'],
                ['uid' => 14, 'hidden' => false, 'depth' => 0, 'recordType' => 'header'],
                ['uid' => 13, 'hidden' => false, 'depth' => 0, 'recordType' => 'textpic'],
            ],
            $this->find('tt_content', 11)
        );
    }

    /**
     * @return iterable<string, array{currentUid: int, module: string, expected: list<int>}>
     */
    public static function hiddenElementsSwitchedOffDataProvider(): iterable
    {
        yield 'page module' => [
            'currentUid' => 11,
            'module' => 'web_layout',
            'expected' => [11, 15, 14, 13],
        ];
        yield 'unknown module' => [
            'currentUid' => 11,
            'module' => '',
            'expected' => [11, 15, 14, 13],
        ];
        yield 'the open record always counts' => [
            'currentUid' => 12,
            'module' => 'web_layout',
            'expected' => [11, 15, 12, 14, 13],
        ];
        yield 'the list module has no such switch' => [
            'currentUid' => 11,
            'module' => 'web_list',
            'expected' => [11, 15, 12, 14, 13],
        ];
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('hiddenElementsSwitchedOffDataProvider')]
    public function hiddenElementsAreLeftOutLikeInThePageModule(int $currentUid, string $module, array $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $this->setShowHidden($this->logIn(self::ADMIN), false);

        self::assertSame($expected, $this->findUids('tt_content', $currentUid, $module));
    }

    #[Test]
    public function startAndEndTimeCountAsHidden(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/hidden_by_date.csv');
        $this->logIn(self::ADMIN);

        self::assertSame(
            [51 => false, 52 => true, 53 => true, 54 => true, 55 => false],
            array_column($this->find('tt_content', 51), 'hidden', 'uid')
        );
    }

    #[Test]
    public function otherTablesAreOrderedByDefaultSortingAndAlwaysIncludeHiddenRecords(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/other_tables.csv');
        $this->setShowHidden($this->logIn(self::ADMIN), false);

        // Title, case-insensitive: Authors (hidden), editors, Members. No record types.
        self::assertSame(
            [
                ['uid' => 2, 'hidden' => true, 'depth' => 0, 'recordType' => ''],
                ['uid' => 3, 'hidden' => false, 'depth' => 0, 'recordType' => ''],
                ['uid' => 1, 'hidden' => false, 'depth' => 0, 'recordType' => ''],
            ],
            $this->find('fe_groups', 1)
        );
    }

    #[Test]
    public function descendingDefaultSortingIsRespected(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/other_tables.csv');
        $this->logIn(self::ADMIN);

        self::assertSame([2, 3, 1], $this->findUids('sys_news', 1));
    }

    #[Test]
    public function workspaceVersionsAreIgnoredInLiveWorkspace(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/workspace.csv');
        $this->logIn(self::ADMIN);

        self::assertSame([61, 62, 63, 64, 66], $this->findUids('tt_content', 61));
    }

    /**
     * 62 is sorted to the end, 63 deleted, 64 moved to another page, 65 moved into the page,
     * 66 has another content type and 75 is new. All with their live uid.
     */
    #[Test]
    public function workspaceVersionsAreAppliedInWorkspace(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/workspace.csv');
        $this->logIn(self::ADMIN)->workspace = 1;

        self::assertSame(
            [61 => 'text', 65 => 'text', 66 => 'header', 75 => 'text', 62 => 'text'],
            array_column($this->find('tt_content', 61), 'recordType', 'uid')
        );
    }

    /**
     * @return list<array{uid: int, hidden: bool, depth: int, recordType: string}>
     */
    private function find(string $table, int $currentUid, string $module = 'web_layout'): array
    {
        $record = BackendUtility::getRecordWSOL($table, $currentUid);
        self::assertIsArray($record);
        return $this->get(SiblingFinder::class)->find(
            $this->get(TcaSchemaFactory::class)->get($table),
            $record,
            $currentUid,
            $module
        );
    }

    /**
     * @return list<int>
     */
    private function findUids(string $table, int $currentUid, string $module = 'web_layout'): array
    {
        return array_column($this->find($table, $currentUid, $module), 'uid');
    }
}
