<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Unit\Event;

use Ayacoo\Quickselection\Event\ModifyQuickSelectionEvent;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ModifyQuickSelectionEventTest extends UnitTestCase
{
    private const TEXT = ['uid' => 11, 'hidden' => false, 'depth' => 0, 'recordType' => 'text'];
    private const TEXTPIC = ['uid' => 12, 'hidden' => false, 'depth' => 0, 'recordType' => 'textpic'];
    private const HEADER = ['uid' => 13, 'hidden' => true, 'depth' => 1, 'recordType' => 'header'];

    #[Test]
    public function gettersReturnConstructorArguments(): void
    {
        $subject = new ModifyQuickSelectionEvent([self::TEXT, self::TEXTPIC], 'tt_content', 12, ['uid' => 12, 'pid' => 5], 'web_layout');

        self::assertSame([self::TEXT, self::TEXTPIC], $subject->getRecords());
        self::assertSame('tt_content', $subject->getTable());
        self::assertSame(12, $subject->getCurrentUid());
        self::assertSame(['uid' => 12, 'pid' => 5], $subject->getCurrentRecord());
        self::assertSame('web_layout', $subject->getModule());
    }

    #[Test]
    public function setRecordsReplacesRecords(): void
    {
        $subject = $this->createSubject();

        $subject->setRecords([self::HEADER, self::TEXT]);

        self::assertSame([self::HEADER, self::TEXT], $subject->getRecords());
    }

    /**
     * array_filter() keeps the keys, but the position of a record is determined by its index
     */
    #[Test]
    public function setRecordsReindexesFilteredRecords(): void
    {
        $subject = $this->createSubject();

        $subject->setRecords(array_filter(
            $subject->getRecords(),
            static fn(array $record): bool => $record['recordType'] !== 'text'
        ));

        self::assertSame([0 => self::TEXTPIC, 1 => self::HEADER], $subject->getRecords());
    }

    private function createSubject(): ModifyQuickSelectionEvent
    {
        return new ModifyQuickSelectionEvent([self::TEXT, self::TEXTPIC, self::HEADER], 'tt_content', 12, ['uid' => 12], '');
    }
}
