<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Functional\Navigation;

use Ayacoo\Quickselection\Navigation\RecordNavigationResolver;
use Ayacoo\Quickselection\Tests\Functional\AbstractQuickSelectionTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class RecordNavigationResolverTest extends AbstractQuickSelectionTestCase
{
    private RecordNavigationResolver $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/other_tables.csv');
        $this->subject = $this->get(RecordNavigationResolver::class);
    }

    /**
     * @return iterable<string, array{uid: int, position: int, previous: ?int, next: ?int}>
     */
    public static function positionDataProvider(): iterable
    {
        yield 'first' => ['uid' => 11, 'position' => 1, 'previous' => null, 'next' => 15];
        yield 'in the middle' => ['uid' => 12, 'position' => 3, 'previous' => 15, 'next' => 14];
        yield 'last' => ['uid' => 13, 'position' => 5, 'previous' => 14, 'next' => null];
    }

    #[Test]
    #[DataProvider('positionDataProvider')]
    public function resolveReturnsPositionAndNeighbours(int $uid, int $position, ?int $previous, ?int $next): void
    {
        $this->logIn(self::ADMIN);

        $navigation = $this->subject->resolve('tt_content', $uid);

        self::assertNotNull($navigation);
        self::assertSame('tt_content', $navigation->table);
        self::assertSame($position, $navigation->position);
        self::assertSame(5, $navigation->total);
        self::assertSame($previous, $navigation->previous?->uid);
        self::assertSame($next, $navigation->next?->uid);
    }

    #[Test]
    public function neighboursHaveATitle(): void
    {
        $this->logIn(self::ADMIN);

        self::assertSame('Beta', $this->subject->resolve('tt_content', 11)?->next?->title);
    }

    /**
     * The editor may not edit the content type "header" (uid 14): it counts, but is skipped
     */
    #[Test]
    public function neighboursWithoutEditPermissionAreSkipped(): void
    {
        $this->logIn(self::EDITOR);

        $navigation = $this->subject->resolve('tt_content', 12);

        self::assertSame(3, $navigation?->position);
        self::assertSame(5, $navigation?->total);
        self::assertSame(13, $navigation?->next?->uid);
    }

    #[Test]
    public function pageWithoutContentPermissionHasPositionButNoNeighbours(): void
    {
        $this->logIn(self::EDITOR);

        $navigation = $this->subject->resolve('tt_content', 41);

        self::assertSame(1, $navigation?->position);
        self::assertSame(2, $navigation?->total);
        self::assertNull($navigation?->next);
    }

    /**
     * @return iterable<string, array{user: int, table: string, uid: int}>
     */
    public static function noAccessDataProvider(): iterable
    {
        yield 'unknown record' => ['user' => self::ADMIN, 'table' => 'tt_content', 'uid' => 999];
        yield 'new record' => ['user' => self::ADMIN, 'table' => 'tt_content', 'uid' => 0];
        yield 'deleted record' => ['user' => self::ADMIN, 'table' => 'tt_content', 'uid' => 19];
        yield 'unknown table' => ['user' => self::ADMIN, 'table' => 'tx_unknown', 'uid' => 1];
        yield 'table not enabled for the quick selection' => ['user' => self::ADMIN, 'table' => 'fe_groups', 'uid' => 1];
        yield 'table may not be modified' => ['user' => self::READER, 'table' => 'tt_content', 'uid' => 11];
        yield 'language not allowed' => ['user' => self::EDITOR, 'table' => 'tt_content', 'uid' => 17];
        yield 'page not visible' => ['user' => self::EDITOR, 'table' => 'tt_content', 'uid' => 31];
        yield 'page itself not visible' => ['user' => self::EDITOR, 'table' => 'pages', 'uid' => 12];
    }

    #[Test]
    #[DataProvider('noAccessDataProvider')]
    public function nothingIsReturnedWithoutAccess(int $user, string $table, int $uid): void
    {
        $this->logIn($user);

        self::assertNull($this->subject->resolve($table, $uid));
        self::assertNull($this->subject->getQuickSelection($table, $uid));
    }

    #[Test]
    public function nothingIsReturnedWithoutBackendUser(): void
    {
        unset($GLOBALS['BE_USER']);

        self::assertNull($this->subject->resolve('tt_content', 11));
        self::assertNull($this->subject->getQuickSelection('tt_content', 11));
    }

    #[Test]
    public function singleRecordHasNoNavigation(): void
    {
        $this->logIn(self::ADMIN);

        self::assertNull($this->subject->resolve('tt_content', 21));
    }

    #[Test]
    public function furtherTableIsAvailableIfEnabledForTheUser(): void
    {
        $this->logIn(self::ADMIN_WITH_TABLES);

        $navigation = $this->subject->resolve('fe_groups', 3);

        self::assertSame(2, $navigation?->position);
        self::assertSame(3, $navigation?->total);
    }

    #[Test]
    public function pagesTheEditorCannotSeeAreLeftOut(): void
    {
        $this->logIn(self::EDITOR);

        $quickSelection = $this->subject->getQuickSelection('pages', 10);

        self::assertSame([10, 11, 13], array_column($quickSelection['items'] ?? [], 'uid'));
        self::assertSame(3, $quickSelection['total'] ?? null);
    }

    #[Test]
    public function administratorsSeeAllPages(): void
    {
        $this->logIn(self::ADMIN_WITH_TABLES);

        self::assertSame([10, 11, 12, 13], array_column($this->subject->getQuickSelection('pages', 10)['items'] ?? [], 'uid'));
    }

    #[Test]
    public function quickSelectionListsAllRecordsWithTheirState(): void
    {
        $this->logIn(self::EDITOR);

        $quickSelection = $this->subject->getQuickSelection('tt_content', 15);

        self::assertNotNull($quickSelection);
        self::assertSame(
            ['total' => 5, 'complete' => true, 'skippedBefore' => 0, 'skippedAfter' => 0, 'matches' => null],
            array_diff_key($quickSelection, ['items' => true])
        );
        self::assertSame(
            [11 => 'Alpha', 15 => 'Beta', 12 => 'Gamma', 14 => 'Delta', 13 => 'Epsilon'],
            array_column($quickSelection['items'], 'title', 'uid')
        );
        self::assertSame([15], $this->getUidsWith($quickSelection['items'], 'current', true));
        self::assertSame([12], $this->getUidsWith($quickSelection['items'], 'hidden', true));
        self::assertSame([14], $this->getUidsWith($quickSelection['items'], 'editable', false));
        self::assertSame('overlay-hidden', $quickSelection['items'][2]['overlay']);
        self::assertNull($quickSelection['items'][0]['overlay']);
    }

    #[Test]
    public function titleIsCroppedToTheTitleLengthOfTheUser(): void
    {
        $title = 'A title that is longer than the user wants to see';
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['header' => $title], ['uid' => 11]);
        $this->logIn(self::ADMIN)->uc['titleLen'] = 10;

        $item = $this->subject->getQuickSelection('tt_content', 11)['items'][0] ?? [];

        self::assertStringStartsWith('A title', $item['title']);
        self::assertLessThanOrEqual(13, mb_strlen($item['title']));
        self::assertSame($title, $item['fullTitle']);
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<int>
     */
    private function getUidsWith(array $items, string $key, bool $value): array
    {
        return array_column(array_filter($items, static fn(array $item): bool => $item[$key] === $value), 'uid');
    }
}
