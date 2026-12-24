<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Functional\Navigation;

use Ayacoo\Quickselection\Navigation\RecordNavigationResolver;
use Ayacoo\Quickselection\Tests\Functional\AbstractQuickSelectionTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;

/**
 * Columns with more than RecordNavigationResolver::LIST_LIMIT (200) records: uid 1001 "Element 001"
 * to uid 1250 "Element 250"
 */
final class LongListTest extends AbstractQuickSelectionTestCase
{
    private const TOTAL = 250;
    private const FIRST_UID = 1001;
    private const LAST_UID = 1250;

    private RecordNavigationResolver $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertElements(self::TOTAL);
        $this->logIn(self::ADMIN);
        $this->subject = $this->get(RecordNavigationResolver::class);
    }

    /**
     * @return iterable<string, array{uid: int, skippedBefore: int, skippedAfter: int}>
     */
    public static function sectionDataProvider(): iterable
    {
        yield 'first record' => ['uid' => self::FIRST_UID, 'skippedBefore' => 0, 'skippedAfter' => 50];
        yield 'record in the middle' => ['uid' => 1125, 'skippedBefore' => 24, 'skippedAfter' => 26];
        yield 'last record' => ['uid' => self::LAST_UID, 'skippedBefore' => 50, 'skippedAfter' => 0];
    }

    #[Test]
    #[DataProvider('sectionDataProvider')]
    public function listIsLimitedToTheRecordsAroundTheCurrentOne(int $uid, int $skippedBefore, int $skippedAfter): void
    {
        $quickSelection = $this->subject->getQuickSelection('tt_content', $uid);

        self::assertNotNull($quickSelection);
        self::assertFalse($quickSelection['complete']);
        self::assertSame(self::TOTAL, $quickSelection['total']);
        self::assertSame($skippedBefore, $quickSelection['skippedBefore']);
        self::assertSame($skippedAfter, $quickSelection['skippedAfter']);
        self::assertSame(
            range(self::FIRST_UID + $skippedBefore, self::LAST_UID - $skippedAfter),
            array_column($quickSelection['items'], 'uid')
        );
        self::assertContains($uid, array_column($quickSelection['items'], 'uid'));
    }

    #[Test]
    public function positionCountsAllRecords(): void
    {
        $navigation = $this->subject->resolve('tt_content', self::LAST_UID);

        self::assertSame(self::TOTAL, $navigation?->position);
        self::assertSame(self::TOTAL, $navigation?->total);
    }

    /**
     * @return iterable<string, array{search: string, expected: list<int>}>
     */
    public static function searchDataProvider(): iterable
    {
        yield 'title' => ['search' => 'Element 12', 'expected' => range(1120, 1129)];
        yield 'case-insensitive and trimmed' => ['search' => ' eLEMENT 007 ', 'expected' => [1007]];
        yield 'uid' => ['search' => '[1250]', 'expected' => [1250]];
        yield 'no match' => ['search' => 'unknown', 'expected' => []];
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('searchDataProvider')]
    public function searchFindsRecordsOfTheWholeColumn(string $search, array $expected): void
    {
        $quickSelection = $this->subject->getQuickSelection('tt_content', self::FIRST_UID, '', $search);

        self::assertNotNull($quickSelection);
        self::assertSame($expected, array_column($quickSelection['items'], 'uid'));
        self::assertSame(count($expected), $quickSelection['matches']);
        self::assertSame(self::TOTAL, $quickSelection['total']);
    }

    #[Test]
    public function searchResultIsLimited(): void
    {
        $quickSelection = $this->subject->getQuickSelection('tt_content', self::FIRST_UID, '', 'element');

        self::assertSame(self::TOTAL, $quickSelection['matches'] ?? null);
        self::assertCount(RecordNavigationResolver::LIST_LIMIT, $quickSelection['items'] ?? []);
    }

    /**
     * The browser filters complete lists, so the search term is ignored
     */
    #[Test]
    public function listUpToTheLimitIsCompleteAndIgnoresTheSearch(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')->executeStatement(
            'DELETE FROM tt_content WHERE uid > ' . (self::FIRST_UID + RecordNavigationResolver::LIST_LIMIT - 1)
        );

        $quickSelection = $this->subject->getQuickSelection('tt_content', self::FIRST_UID, '', 'unknown');

        self::assertTrue($quickSelection['complete'] ?? null);
        self::assertNull($quickSelection['matches'] ?? null);
        self::assertCount(RecordNavigationResolver::LIST_LIMIT, $quickSelection['items'] ?? []);
    }

    private function insertElements(int $count): void
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = [self::FIRST_UID + $i, 10, $i + 1, 'text', sprintf('Element %03d', $i + 1)];
        }
        $connection = $this->getConnectionPool()->getConnectionForTable('tt_content');
        // In chunks, as SQLite limits the number of placeholders
        foreach (array_chunk($rows, 100) as $chunk) {
            $connection->bulkInsert(
                'tt_content',
                $chunk,
                ['uid', 'pid', 'sorting', 'CType', 'header'],
                [Connection::PARAM_INT, Connection::PARAM_INT, Connection::PARAM_INT, Connection::PARAM_STR, Connection::PARAM_STR]
            );
        }
    }
}
