<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Functional\Event;

use Ayacoo\Quickselection\Event\ModifyQuickSelectionEvent;
use Ayacoo\Quickselection\Navigation\RecordNavigationResolver;
use Ayacoo\Quickselection\Tests\Functional\AbstractQuickSelectionTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Listeners change everything the editor sees: position, previous/next and the list
 */
final class ModifyQuickSelectionEventTest extends AbstractQuickSelectionTestCase
{
    private RecordNavigationResolver $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $this->subject = $this->get(RecordNavigationResolver::class);
    }

    #[Test]
    public function eventContainsTheRecordsAndTheirContext(): void
    {
        $this->logIn(self::ADMIN);
        $event = null;
        $this->addEventListener(ModifyQuickSelectionEvent::class, static function (ModifyQuickSelectionEvent $dispatched) use (&$event): void {
            $event = $dispatched;
        });

        $this->subject->resolve('tt_content', 15, 'web_layout');

        self::assertInstanceOf(ModifyQuickSelectionEvent::class, $event);
        self::assertSame([11, 15, 12, 14, 13], array_column($event->getRecords(), 'uid'));
        self::assertSame('tt_content', $event->getTable());
        self::assertSame(15, $event->getCurrentUid());
        self::assertSame('Beta', $event->getCurrentRecord()['header']);
        self::assertSame('web_layout', $event->getModule());
    }

    /**
     * The example of the README: 11 and 12 have the CType "text"
     */
    #[Test]
    public function removedRecordsDoNotCount(): void
    {
        $this->logIn(self::ADMIN);
        $this->hideTextElements();

        $navigation = $this->subject->resolve('tt_content', 15);

        self::assertSame(1, $navigation?->position);
        self::assertSame(3, $navigation?->total);
        self::assertNull($navigation?->previous);
        self::assertSame(14, $navigation?->next?->uid);
        self::assertSame([15, 14, 13], $this->getListedUids(15));
    }

    /**
     * The example of the README: an open text element stays in the list
     */
    #[Test]
    public function openRecordCanBeKept(): void
    {
        $this->logIn(self::ADMIN);
        $this->hideTextElements();

        self::assertSame(2, $this->subject->resolve('tt_content', 12)?->position);
        self::assertSame([15, 12, 14, 13], $this->getListedUids(12));
    }

    #[Test]
    public function withoutTheOpenRecordThereIsNoQuickSelection(): void
    {
        $this->logIn(self::ADMIN);
        $this->addEventListener(ModifyQuickSelectionEvent::class, static function (ModifyQuickSelectionEvent $event): void {
            $event->setRecords(array_filter(
                $event->getRecords(),
                static fn(array $record): bool => $record['uid'] !== $event->getCurrentUid()
            ));
        });

        self::assertNull($this->subject->resolve('tt_content', 15));
        self::assertNull($this->subject->getQuickSelection('tt_content', 15));
    }

    #[Test]
    public function recordsCanBeReordered(): void
    {
        $this->logIn(self::ADMIN);
        $this->addEventListener(ModifyQuickSelectionEvent::class, static function (ModifyQuickSelectionEvent $event): void {
            $event->setRecords(array_reverse($event->getRecords()));
        });

        $navigation = $this->subject->resolve('tt_content', 15);

        self::assertSame(4, $navigation?->position);
        self::assertSame(12, $navigation?->previous?->uid);
        self::assertSame(11, $navigation?->next?->uid);
        self::assertSame([13, 14, 12, 15, 11], $this->getListedUids(15));
    }

    #[Test]
    public function recordsCanBeAdded(): void
    {
        $this->logIn(self::ADMIN);
        $this->addRecord(16);

        self::assertSame(6, $this->subject->resolve('tt_content', 13)?->total);
        self::assertSame(16, $this->subject->resolve('tt_content', 13)?->next?->uid);
        self::assertSame([11, 15, 12, 14, 13, 16], $this->getListedUids(13));
    }

    #[Test]
    public function addedPagesTheEditorCannotSeeAreRemoved(): void
    {
        $this->logIn(self::EDITOR);
        $this->addRecord(12);

        self::assertSame([10, 11, 13], $this->getListedUids(10, 'pages'));
    }

    /**
     * @return iterable<string, array{table: string, uid: int}>
     */
    public static function noAccessDataProvider(): iterable
    {
        yield 'content element on a page that is not visible' => ['table' => 'tt_content', 'uid' => 31];
        yield 'page that is not visible' => ['table' => 'pages', 'uid' => 12];
    }

    /**
     * The event must not disclose records the user has no access to
     */
    #[Test]
    #[DataProvider('noAccessDataProvider')]
    public function eventIsNotDispatchedWithoutAccess(string $table, int $uid): void
    {
        $this->logIn(self::EDITOR);
        $dispatched = false;
        $this->addEventListener(ModifyQuickSelectionEvent::class, static function () use (&$dispatched): void {
            $dispatched = true;
        });

        $this->subject->resolve($table, $uid);

        self::assertFalse($dispatched);
    }

    private function hideTextElements(): void
    {
        $this->addEventListener(ModifyQuickSelectionEvent::class, static function (ModifyQuickSelectionEvent $event): void {
            $event->setRecords(array_filter(
                $event->getRecords(),
                static fn(array $record): bool => $record['recordType'] !== 'text'
                    || $record['uid'] === $event->getCurrentUid()
            ));
        });
    }

    private function addRecord(int $uid): void
    {
        $this->addEventListener(ModifyQuickSelectionEvent::class, static function (ModifyQuickSelectionEvent $event) use ($uid): void {
            $event->setRecords([
                ...$event->getRecords(),
                ['uid' => $uid, 'hidden' => false, 'depth' => 0, 'recordType' => ''],
            ]);
        });
    }

    /**
     * @return list<int>
     */
    private function getListedUids(int $uid, string $table = 'tt_content'): array
    {
        return array_column($this->subject->getQuickSelection($table, $uid)['items'] ?? [], 'uid');
    }
}
