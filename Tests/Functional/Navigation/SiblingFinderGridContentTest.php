<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Functional\Navigation;

use Ayacoo\Quickselection\Navigation\SiblingFinder;
use Ayacoo\Quickselection\Tests\Functional\AbstractQuickSelectionTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Content elements in grids (EXT:container), with and without the user setting "include the
 * content of grids"
 */
final class SiblingFinderGridContentTest extends AbstractQuickSelectionTestCase
{
    protected array $testExtensionsToLoad = [
        'b13/container',
        'quickselection',
        __DIR__ . '/../Fixtures/Extensions/quickselection_container',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/grid.csv');
    }

    #[Test]
    public function withoutUserSettingOnlyTheSameGridColumnCounts(): void
    {
        $this->logIn(self::ADMIN);

        self::assertSame([101 => 0, 102 => 0, 103 => 0, 104 => 0], $this->findDepths(101));
        self::assertSame([113 => 0, 112 => 0], $this->findDepths(112));
        self::assertSame([121 => 0], $this->findDepths(121));
    }

    /**
     * Each grid is followed by its columns in the order of the grid configuration (left, right),
     * although the right column has the lower sorting. The result is the same for each element.
     */
    #[Test]
    public function withUserSettingGridsAreFollowedByTheirContent(): void
    {
        $this->logInWithGridContent();
        $expected = [101 => 0, 102 => 0, 113 => 1, 112 => 1, 121 => 2, 111 => 1, 103 => 0, 104 => 0, 131 => 1, 132 => 1];

        self::assertSame($expected, $this->findDepths(101));
        self::assertSame($expected, $this->findDepths(111));
        self::assertSame($expected, $this->findDepths(121));
    }

    #[Test]
    public function gridContentHasRecordType(): void
    {
        $this->logInWithGridContent();

        $recordTypes = array_column($this->find(101), 'recordType', 'uid');

        self::assertSame('quickselection_grid', $recordTypes[112]);
        self::assertSame('text', $recordTypes[121]);
    }

    #[Test]
    public function contentOfHiddenGridIsLeftOutWithTheGrid(): void
    {
        $this->logInWithGridContent(showHidden: false);

        self::assertSame([101, 102, 113, 112, 121, 111, 103], array_keys($this->findDepths(101)));
    }

    #[Test]
    public function hiddenGridOfTheOpenRecordIsIncluded(): void
    {
        $this->logInWithGridContent(showHidden: false);

        self::assertSame([101, 102, 113, 112, 121, 111, 103, 104, 131, 132], array_keys($this->findDepths(132)));
    }

    /**
     * Translated children in connected mode refer to the grid in the default language
     */
    #[Test]
    public function translatedGridContentBelongsToTheTranslatedGrid(): void
    {
        $this->logInWithGridContent();

        self::assertSame([141 => 0, 142 => 1, 143 => 0], $this->findDepths(142));
    }

    private function logInWithGridContent(bool $showHidden = true): void
    {
        $backendUser = $this->logIn(self::ADMIN);
        $backendUser->uc[SiblingFinder::USER_SETTING_GRID_CONTENT] = 1;
        $this->setShowHidden($backendUser, $showHidden);
    }

    /**
     * @return list<array{uid: int, hidden: bool, depth: int, recordType: string}>
     */
    private function find(int $currentUid): array
    {
        $record = BackendUtility::getRecordWSOL('tt_content', $currentUid);
        self::assertIsArray($record);
        return $this->get(SiblingFinder::class)->find(
            $this->get(TcaSchemaFactory::class)->get('tt_content'),
            $record,
            $currentUid,
            'web_layout'
        );
    }

    /**
     * @return array<int, int> uid => depth
     */
    private function findDepths(int $currentUid): array
    {
        return array_column($this->find($currentUid), 'depth', 'uid');
    }
}
