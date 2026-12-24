<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Functional\Navigation;

use Ayacoo\Quickselection\Event\ModifyQuickSelectionEvent;
use Ayacoo\Quickselection\Navigation\RecordNavigationResolver;
use Ayacoo\Quickselection\Tests\Functional\AbstractQuickSelectionTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Access of an editor with webmounts, translated pages and workspaces, see Fixtures/access.csv.
 * Records the editor must never see have "SECRET" in their title.
 */
final class AccessTest extends AbstractQuickSelectionTestCase
{
    private const LIVE = 0;
    private const OWN_WORKSPACE = 1;
    private const FOREIGN_WORKSPACE = 2;

    protected array $coreExtensionsToLoad = ['workspaces'];

    private RecordNavigationResolver $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/access.csv');
        $this->subject = $this->get(RecordNavigationResolver::class);
    }

    #[Test]
    public function recordsWithinTheWebmountAreListed(): void
    {
        $this->update('be_users', self::EDITOR, ['db_mountpoints' => '11']);
        $this->logIn(self::EDITOR);

        self::assertSame([21, 22], $this->getListedUids('tt_content', 21));
        self::assertSame([101, 102], $this->getListedUids('pages', 101));
    }

    /**
     * @return iterable<string, array{mounts: string, table: string, uid: int}>
     */
    public static function outsideTheWebmountDataProvider(): iterable
    {
        yield 'content of another page' => ['mounts' => '11', 'table' => 'tt_content', 'uid' => 11];
        yield 'another page' => ['mounts' => '11', 'table' => 'pages', 'uid' => 10];
        yield 'the mounted page itself, its siblings are outside' => ['mounts' => '11', 'table' => 'pages', 'uid' => 11];
        yield 'mounted siblings, but not their parent' => ['mounts' => '10,11', 'table' => 'pages', 'uid' => 10];
        yield 'page within the mount that is not visible' => ['mounts' => '11', 'table' => 'pages', 'uid' => 103];
        yield 'no mount: content' => ['mounts' => '', 'table' => 'tt_content', 'uid' => 11];
        yield 'no mount: page' => ['mounts' => '', 'table' => 'pages', 'uid' => 10];
    }

    /**
     * The page permissions alone would allow the access
     */
    #[Test]
    #[DataProvider('outsideTheWebmountDataProvider')]
    public function nothingIsReturnedOutsideTheWebmount(string $mounts, string $table, int $uid): void
    {
        $this->update('be_users', self::EDITOR, ['db_mountpoints' => $mounts]);
        $this->logIn(self::EDITOR);

        $this->assertNoAccess($table, $uid);
    }

    /**
     * 212 is the translation of a page that is not visible, 214 is not visible itself
     */
    #[Test]
    public function translatedPagesNeedAccessToBothPages(): void
    {
        $this->allowTranslations();
        $this->logIn(self::EDITOR);

        self::assertSame([210, 211, 213], $this->getListedUids('pages', 210));
        $this->assertNoAccess('pages', 212);
        $this->assertNoAccess('pages', 214);
    }

    #[Test]
    public function translatedPagesNeedAccessToTheLanguage(): void
    {
        $this->logIn(self::EDITOR);

        $this->assertNoAccess('pages', 210);
    }

    /**
     * Like in the edit form: everybody may edit the translation 213, but not its original page 13
     */
    #[Test]
    public function permissionsOfTheOriginalPageDecideWhetherATranslationIsEditable(): void
    {
        $this->allowTranslations();
        $this->logIn(self::EDITOR);

        self::assertSame([210 => true, 211 => true, 213 => false], $this->getEditable('pages', 210));
        self::assertNull($this->subject->resolve('pages', 211)?->next);
    }

    /**
     * Like in the edit form: 11 gets a page type the editor may not use
     */
    #[Test]
    public function pagesOfATypeThatIsNotAllowedAreNotEditable(): void
    {
        $this->update('pages', 11, ['doktype' => 254]);
        $this->logIn(self::EDITOR);

        self::assertSame([10 => true, 11 => false, 13 => false, 15 => true], $this->getEditable('pages', 10));
        self::assertSame(15, $this->subject->resolve('pages', 10)?->next?->uid);
    }

    #[Test]
    public function editorSeesTheVersionsOfTheOwnWorkspaceOnly(): void
    {
        $this->logInToWorkspace(self::OWN_WORKSPACE);

        // 301 is moved to a page that is not visible, 302 from there into this page, 303 is new
        self::assertSame([302, 303, 311], $this->getListedUids('tt_content', 311));
        // The version of page 15 is not visible, page 16 is new in the workspace
        self::assertSame([10, 11, 13, 16], $this->getListedUids('pages', 10));
        foreach ([['tt_content', 301], ['tt_content', 304], ['pages', 15], ['pages', 17]] as [$table, $uid]) {
            $this->assertNoAccess($table, $uid);
        }
    }

    #[Test]
    public function editorSeesNoVersionsInTheLiveWorkspace(): void
    {
        $this->logIn(self::EDITOR);

        self::assertSame([301, 311], $this->getListedUids('tt_content', 311));
        self::assertSame([10, 11, 13, 15], $this->getListedUids('pages', 10));
        foreach ([['tt_content', 302], ['tt_content', 303], ['tt_content', 304], ['pages', 16], ['pages', 17]] as [$table, $uid]) {
            $this->assertNoAccess($table, $uid);
        }
    }

    /**
     * @return iterable<string, array{uid: int, workspace: int}>
     */
    public static function addedPageDataProvider(): iterable
    {
        yield 'page that is not visible' => ['uid' => 12, 'workspace' => self::LIVE];
        yield 'translation in a language that is not allowed' => ['uid' => 210, 'workspace' => self::LIVE];
        yield 'page of a workspace, in live' => ['uid' => 16, 'workspace' => self::LIVE];
        yield 'page of another workspace, in live' => ['uid' => 17, 'workspace' => self::LIVE];
        yield 'page of another workspace, in the own one' => ['uid' => 17, 'workspace' => self::OWN_WORKSPACE];
    }

    #[Test]
    #[DataProvider('addedPageDataProvider')]
    public function pagesTheEditorCannotSeeAreRemovedAfterTheEvent(int $uid, int $workspace): void
    {
        $this->addRecord($uid);
        $this->logInToWorkspace($workspace);

        $listedUids = $this->getListedUids('pages', 10);

        self::assertContains(11, $listedUids);
        self::assertNotContains($uid, $listedUids);
    }

    #[Test]
    public function addedRecordOfAnotherWorkspaceIsNotEditable(): void
    {
        $this->addRecord(304);
        $this->logIn(self::EDITOR);

        self::assertSame([301 => true, 311 => true, 304 => false], $this->getEditable('tt_content', 311));
        self::assertNull($this->subject->resolve('tt_content', 311)?->next);
    }

    #[Test]
    public function addedRootLevelRecordIsNotEditable(): void
    {
        $this->update('be_groups', 1, ['tx_quickselection_tables' => 'fe_groups']);
        $this->addRecord(1);
        $this->logIn(self::EDITOR);

        self::assertSame([2 => true, 1 => false], $this->getEditable('fe_groups', 2));
    }

    /**
     * Workspace "Foreign" belongs to the administrator
     */
    #[Test]
    public function editorCannotEnterTheForeignWorkspace(): void
    {
        $backendUser = $this->logIn(self::EDITOR);
        $backendUser->setWorkspace(self::FOREIGN_WORKSPACE);

        self::assertNotSame(self::FOREIGN_WORKSPACE, $backendUser->workspace);
    }

    private function logInToWorkspace(int $workspace): void
    {
        $backendUser = $this->logIn(self::EDITOR);
        $backendUser->setWorkspace($workspace);
        self::assertSame($workspace, $backendUser->workspace);
    }

    private function allowTranslations(): void
    {
        $this->update('be_groups', 1, ['allowed_languages' => '0,1']);
    }

    /**
     * @param array<string, int|string> $fields
     */
    private function update(string $table, int $uid, array $fields): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, $fields, ['uid' => $uid]);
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

    private function assertNoAccess(string $table, int $uid): void
    {
        self::assertNull($this->subject->resolve($table, $uid), $table . ':' . $uid);
        self::assertNull($this->subject->getQuickSelection($table, $uid), $table . ':' . $uid);
    }

    /**
     * @return list<int>
     */
    private function getListedUids(string $table, int $uid): array
    {
        $quickSelection = $this->subject->getQuickSelection($table, $uid);
        self::assertStringNotContainsString('SECRET', json_encode($quickSelection, JSON_THROW_ON_ERROR));
        return array_column($quickSelection['items'] ?? [], 'uid');
    }

    /**
     * @return array<int, bool>
     */
    private function getEditable(string $table, int $uid): array
    {
        return array_column($this->subject->getQuickSelection($table, $uid)['items'] ?? [], 'editable', 'uid');
    }
}
