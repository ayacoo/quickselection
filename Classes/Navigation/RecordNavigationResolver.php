<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Navigation;

use Ayacoo\Quickselection\Compatibility\Typo3Compatibility;
use Ayacoo\Quickselection\Event\ModifyQuickSelectionEvent;
use Ayacoo\Quickselection\Permission\TablePermission;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Position of a record among its siblings (see SiblingFinder), the nearest neighbours the
 * backend user may edit, and the list for the quick selection.
 */
final readonly class RecordNavigationResolver
{
    /**
     * Upper limit of neighbours checked for edit access in each direction.
     */
    private const MAX_ACCESS_CHECKS = 25;

    private const CHUNK_SIZE = 500;

    /**
     * Up to this many siblings the quick selection lists all of them and the filter works in the
     * browser. With more siblings it lists this many around the current record and the filter
     * searches all siblings on the server (see getQuickSelection()).
     */
    public const LIST_LIMIT = 200;

    public function __construct(
        private SiblingFinder $siblingFinder,
        private WorkspaceOverlay $workspaceOverlay,
        private ConnectionPool $connectionPool,
        private TcaSchemaFactory $tcaSchemaFactory,
        private TablePermission $tablePermission,
        private IconFactory $iconFactory,
        private FrontendInterface $runtimeCache,
        private EventDispatcherInterface $eventDispatcher,
    ) {}

    public function resolve(string $table, int $uid, string $module = ''): ?RecordNavigation
    {
        $context = $this->getContext($table, $uid);
        if ($context === null) {
            return null;
        }
        [$schema, $record, $liveUid] = $context;
        $siblingUids = array_column($this->findSiblings($schema, $record, $liveUid, $module), 'uid');
        $index = array_search($liveUid, $siblingUids, true);
        if ($index === false || count($siblingUids) < 2) {
            return null;
        }

        return new RecordNavigation(
            table: $table,
            position: $index + 1,
            total: count($siblingUids),
            previous: $this->findEditableNeighbour($table, array_reverse(array_slice($siblingUids, 0, $index))),
            next: $this->findEditableNeighbour($table, array_slice($siblingUids, $index + 1)),
        );
    }

    /**
     * The entries of the quick selection, in backend order:
     *
     * - up to LIST_LIMIT siblings: all of them ("complete"), the browser filters them
     * - more siblings, no search term: LIST_LIMIT siblings around the current record; "skippedBefore"
     *   and "skippedAfter" are the numbers of siblings left out before and after them
     * - more siblings and a search term: the first LIST_LIMIT siblings whose "Title [UID]" contains
     *   it, like the filter in the browser; "matches" is the number of all matching siblings
     *
     * Per entry, "title" is cropped to the "titleLen" of the backend user settings, "fullTitle" is
     * the complete title for the tooltip and the filter. "depth" is the nesting level in grids
     * (only with the user setting "include the content of grids").
     *
     * @return array{
     *     items: list<array{uid: int, title: string, fullTitle: string, hidden: bool, depth: int, editable: bool, current: bool, icon: string, overlay: ?string}>,
     *     total: int,
     *     complete: bool,
     *     skippedBefore: int,
     *     skippedAfter: int,
     *     matches: ?int
     * }|null
     */
    public function getQuickSelection(string $table, int $uid, string $module = '', string $search = ''): ?array
    {
        $context = $this->getContext($table, $uid);
        if ($context === null) {
            return null;
        }
        [$schema, $record, $liveUid] = $context;
        $siblings = $this->findSiblings($schema, $record, $liveUid, $module);
        if (!in_array($liveUid, array_column($siblings, 'uid'), true)) {
            return null;
        }
        $total = count($siblings);
        $complete = $total <= self::LIST_LIMIT;
        $search = trim($search);
        $skippedBefore = 0;
        $skippedAfter = 0;
        $matches = null;
        if (!$complete && $search !== '') {
            $found = $this->searchSiblings($schema, $siblings, $search);
            $matches = count($found);
            $siblings = array_slice($found, 0, self::LIST_LIMIT);
        } elseif (!$complete) {
            // The current record in the middle, unless it is close to the start or the end
            $index = (int)array_search($liveUid, array_column($siblings, 'uid'), true);
            $skippedBefore = max(0, min($index - intdiv(self::LIST_LIMIT, 2), $total - self::LIST_LIMIT));
            $siblings = array_slice($siblings, $skippedBefore, self::LIST_LIMIT);
            $skippedAfter = $total - $skippedBefore - count($siblings);
        }

        return [
            'items' => $this->createItems($table, $siblings, $liveUid),
            'total' => $total,
            'complete' => $complete,
            'skippedBefore' => $skippedBefore,
            'skippedAfter' => $skippedAfter,
            'matches' => $matches,
        ];
    }

    /**
     * @param list<array{uid: int, hidden: bool, depth: int, recordType: string}> $siblings
     * @return list<array{uid: int, title: string, fullTitle: string, hidden: bool, depth: int, editable: bool, current: bool, icon: string, overlay: ?string}>
     */
    private function createItems(string $table, array $siblings, int $liveUid): array
    {
        $rows = $this->fetchRecords($table, array_column($siblings, 'uid'));

        $items = [];
        foreach ($siblings as $sibling) {
            $row = $rows[$sibling['uid']] ?? null;
            if ($row === null) {
                continue;
            }
            $icon = $this->iconFactory->getIconForRecord($table, $row, IconSize::SMALL);
            $title = $this->getTitle($table, $row);
            $items[] = [
                'uid' => $sibling['uid'],
                'title' => Typo3Compatibility::cropToTitleLength($title),
                'fullTitle' => $title,
                'hidden' => $sibling['hidden'],
                'depth' => $sibling['depth'],
                'editable' => $this->isEditable($table, $row),
                'current' => $sibling['uid'] === $liveUid,
                'icon' => $icon->getIdentifier(),
                'overlay' => $icon->getOverlayIcon()?->getIdentifier(),
            ];
        }
        return $items;
    }

    /**
     * Siblings, modified by the listeners of ModifyQuickSelectionEvent; for the pages table without
     * pages the backend user cannot see in the page tree: page permission "show" with webmount,
     * language and workspace (checked after the event, so listeners cannot add such pages). The
     * current record may be missing, the callers return nothing then.
     *
     * @param array<string, mixed> $record
     * @return list<array{uid: int, hidden: bool, depth: int, recordType: string}>
     */
    private function findSiblings(TcaSchema $schema, array $record, int $liveUid, string $module): array
    {
        $siblings = $this->eventDispatcher->dispatch(new ModifyQuickSelectionEvent(
            records: $this->siblingFinder->find($schema, $record, $liveUid, $module),
            table: $schema->getName(),
            currentUid: $liveUid,
            currentRecord: $record,
            module: $module,
        ))->getRecords();
        $backendUser = $this->getBackendUser();
        if ($schema->getName() !== 'pages' || $backendUser === null || $backendUser->isAdmin()) {
            return $siblings;
        }
        $pages = $this->fetchRecords('pages', array_column($siblings, 'uid'));
        return array_values(array_filter(
            $siblings,
            fn(array $sibling): bool => isset($pages[$sibling['uid']])
                && $this->hasLanguageAccess($backendUser, $schema, $pages[$sibling['uid']])
                && $this->isInWorkspace($backendUser, $pages[$sibling['uid']])
                && $backendUser->doesUserHaveAccess($pages[$sibling['uid']], Permission::PAGE_SHOW)
        ));
    }

    /**
     * Siblings whose "Title [UID]" contains the search term (case-insensitive), the same rule as
     * the filter in the browser. Only the fields needed for the title are fetched.
     *
     * @param list<array{uid: int, hidden: bool, depth: int, recordType: string}> $siblings
     * @return list<array{uid: int, hidden: bool, depth: int, recordType: string}>
     */
    private function searchSiblings(TcaSchema $schema, array $siblings, string $search): array
    {
        $table = $schema->getName();
        $needle = mb_strtolower($search);
        $rows = $this->fetchRecords($table, array_column($siblings, 'uid'), $this->getTitleFields($schema));
        return array_values(array_filter(
            $siblings,
            fn(array $sibling): bool => isset($rows[$sibling['uid']])
                && str_contains(mb_strtolower($this->getTitle($table, $rows[$sibling['uid']]) . ' [' . $sibling['uid'] . ']'), $needle)
        ));
    }

    /**
     * Fields BackendUtility::getRecordTitle() needs: the label fields (of all record types), the
     * record type field and the fields for the workspace overlay. All fields ("*") if a user
     * function builds the title, as it may use any field.
     *
     * @return string[]
     */
    private function getTitleFields(TcaSchema $schema): array
    {
        // The label capability exists even without a "label" field (hasCapability() is false then)
        foreach ([$schema, ...$schema->getSubSchemata()] as $currentSchema) {
            if (isset($currentSchema->getCapability(TcaSchemaCapability::Label)->getConfiguration()['generator'])) {
                return ['*'];
            }
        }
        $fields = Typo3Compatibility::getLabelFieldNames($schema->getCapability(TcaSchemaCapability::Label));
        if ($schema->supportsSubSchema()) {
            $fields[] = $schema->getSubSchemaTypeInformation()->getFieldName();
        }
        if ($schema->isLanguageAware()) {
            $fields[] = $schema->getCapability(TcaSchemaCapability::Language)->getLanguageField()->getName();
        }
        $fields = array_filter($fields, static fn(string $field): bool => $schema->hasField($field));
        $systemFields = ['uid', 'pid'];
        if ($schema->isWorkspaceAware()) {
            array_push($systemFields, 't3ver_oid', 't3ver_wsid', 't3ver_state', 't3ver_stage');
        }
        return array_values(array_unique([...$systemFields, ...$fields]));
    }

    /**
     * The record with workspace overlay, its live uid and the schema, if the quick selection is
     * enabled for the table (see TablePermission) and the backend user may see the page/folder
     * (for the pages table also the page itself), the language and modify the table. The uid of
     * the edit form may be the live uid or the uid of a workspace version.
     *
     * @return array{0: TcaSchema, 1: array<string, mixed>, 2: int}|null
     */
    private function getContext(string $table, int $uid): ?array
    {
        $backendUser = $this->getBackendUser();
        if ($uid <= 0 || $backendUser === null || !$this->tcaSchemaFactory->has($table)
            || !$this->tablePermission->isEnabled($backendUser, $table)
            || !$backendUser->check('tables_modify', $table)
        ) {
            return null;
        }
        $schema = $this->tcaSchemaFactory->get($table);
        $rawRecord = BackendUtility::getRecord($table, $uid, $schema->isWorkspaceAware() ? 'uid,t3ver_oid' : 'uid');
        if ($rawRecord === null) {
            return null;
        }
        $liveUid = (int)($rawRecord['t3ver_oid'] ?? 0) > 0 ? (int)$rawRecord['t3ver_oid'] : $uid;
        $record = BackendUtility::getRecordWSOL($table, $liveUid);
        if (!is_array($record) || (int)$record['pid'] < 0) {
            return null;
        }
        if (!$this->hasReadAccess($backendUser, $schema, $record)) {
            return null;
        }
        return [$schema, $record, $liveUid];
    }

    /**
     * Language access and the page permission "show" (with webmount) for the page/folder of the
     * record. For the pages table also for the page itself: the parent only proves that the
     * siblings are within the webmounts, not that the user may see the requested page, whose uid
     * comes from the request.
     *
     * @param array<string, mixed> $record
     */
    private function hasReadAccess(BackendUserAuthentication $backendUser, TcaSchema $schema, array $record): bool
    {
        if (!$this->hasLanguageAccess($backendUser, $schema, $record)) {
            return false;
        }
        if ($backendUser->isAdmin()) {
            return true;
        }
        $permsClause = $backendUser->getPagePermsClause(Permission::PAGE_SHOW);
        if (BackendUtility::readPageAccess((int)$record['pid'], $permsClause) === false) {
            return false;
        }
        return $schema->getName() !== 'pages'
            || BackendUtility::readPageAccess((int)$record['uid'], $permsClause) !== false;
    }

    /**
     * @param array<string, mixed> $record
     */
    private function hasLanguageAccess(BackendUserAuthentication $backendUser, TcaSchema $schema, array $record): bool
    {
        if (!$schema->isLanguageAware()) {
            return true;
        }
        $languageField = $schema->getCapability(TcaSchemaCapability::Language)->getLanguageField()->getName();
        return $backendUser->checkLanguageAccess((int)($record[$languageField] ?? 0));
    }

    /**
     * Live record or version of the current workspace, not a record of another workspace. The
     * siblings always are, but listeners of ModifyQuickSelectionEvent may add any record.
     *
     * @param array<string, mixed> $row record with workspace overlay
     */
    private function isInWorkspace(BackendUserAuthentication $backendUser, array $row): bool
    {
        return in_array((int)($row['t3ver_wsid'] ?? 0), [0, $backendUser->workspace], true);
    }

    /**
     * Same checks as the edit form: record internals (language, authMode, editlock, hooks),
     * workspace (versioning, stage) and the page permission to edit the page or its content.
     *
     * @param array<string, mixed> $row record with workspace overlay
     */
    private function isEditable(string $table, array $row): bool
    {
        $backendUser = $this->getBackendUser();
        if ($backendUser === null) {
            return false;
        }
        if ($backendUser->isAdmin()) {
            return true;
        }
        if (!$this->isInWorkspace($backendUser, $row)) {
            return false;
        }
        $schema = $this->tcaSchemaFactory->get($table);
        if ($backendUser->workspace !== 0) {
            if (!$schema->isWorkspaceAware() && !$backendUser->workspaceAllowsLiveEditingInTable($table)) {
                return false;
            }
            if ((int)($row['t3ver_wsid'] ?? 0) === $backendUser->workspace
                && !$backendUser->workspaceCheckStageForCurrent((int)($row['t3ver_stage'] ?? 0))
            ) {
                return false;
            }
        }
        if (!Typo3Compatibility::isRecordEditable($backendUser, $table, $row)) {
            return false;
        }
        if ($table === 'pages') {
            return $this->isPageEditable($backendUser, $schema, $row);
        }
        $pageId = (int)$row['pid'];
        if ($pageId === 0) {
            // Root level record: only administrators, unless the table lifts the restriction
            return $schema->getCapability(TcaSchemaCapability::RestrictionRootLevel)->shallIgnoreRootLevelRestriction();
        }
        $page = $this->getPage($pageId);
        return $page !== null && $backendUser->doesUserHaveAccess($page, Permission::CONTENT_EDIT);
    }

    /**
     * Same rule as the edit form (DatabaseUserPermissionCheck): the page type must be allowed, and
     * for a translation the permissions of the page in the default language count.
     *
     * @param array<string, mixed> $row page with workspace overlay
     */
    private function isPageEditable(BackendUserAuthentication $backendUser, TcaSchema $schema, array $row): bool
    {
        $pageTypeField = $schema->getSubSchemaTypeInformation()->getFieldName();
        if (!$backendUser->check('pagetypes_select', (string)($row[$pageTypeField] ?? ''))) {
            return false;
        }
        $translationParentField = $schema->getCapability(TcaSchemaCapability::Language)->getTranslationOriginPointerField()->getName();
        $translationParent = (int)($row[$translationParentField] ?? 0);
        $page = $translationParent > 0 ? $this->getPage($translationParent) : $row;
        return $page !== null && $backendUser->doesUserHaveAccess($page, Permission::PAGE_EDIT);
    }

    /**
     * Page with workspace overlay, fetched once per request: siblings mostly share their page,
     * so the access check of a long list needs a single page instead of one per record.
     *
     * @return array<string, mixed>|null
     */
    private function getPage(int $pageId): ?array
    {
        $cacheIdentifier = 'quickselection_page_' . $pageId;
        if ($this->runtimeCache->has($cacheIdentifier)) {
            $page = $this->runtimeCache->get($cacheIdentifier);
            return is_array($page) ? $page : null;
        }
        $page = BackendUtility::getRecordWSOL('pages', $pageId);
        $page = is_array($page) ? $page : null;
        // false, as the runtime cache does not tell a cached null from a missing entry
        $this->runtimeCache->set($cacheIdentifier, $page ?? false);
        return $page;
    }

    /**
     * @param int[] $candidateUids ordered by distance to the current record
     */
    private function findEditableNeighbour(string $table, array $candidateUids): ?NeighbourRecord
    {
        foreach (array_slice($candidateUids, 0, self::MAX_ACCESS_CHECKS) as $candidateUid) {
            $row = BackendUtility::getRecordWSOL($table, $candidateUid);
            if (!is_array($row) || !$this->isEditable($table, $row)) {
                continue;
            }
            return new NeighbourRecord(
                uid: $candidateUid,
                title: Typo3Compatibility::cropToTitleLength($this->getTitle($table, $row)),
            );
        }
        return null;
    }

    /**
     * Records with workspace overlay, in chunks. By default with all fields, as needed for
     * titles, icons and access checks.
     *
     * @param int[] $uids
     * @param string[] $fields
     * @return array<int, array<string, mixed>> indexed by uid
     */
    private function fetchRecords(string $table, array $uids, array $fields = ['*']): array
    {
        $workspace = $this->getBackendUser()?->workspace ?? 0;
        $rows = [];
        foreach (array_chunk($uids, self::CHUNK_SIZE) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
            $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
            $chunkRows = $queryBuilder
                ->select(...$fields)
                ->from($table)
                ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($chunk, Connection::PARAM_INT_ARRAY)))
                ->executeQuery()
                ->fetchAllAssociative();
            // The overlay keeps the live uid
            foreach ($this->workspaceOverlay->apply($table, $chunkRows, $workspace) as $row) {
                $rows[(int)$row['uid']] = $row;
            }
        }
        return $rows;
    }

    /**
     * Record title as the list module shows it, "[No title]" (localized) for records without
     * one. Uncropped; the callers crop it with Typo3Compatibility::cropToTitleLength() to the
     * "titleLen" of the backend user settings.
     *
     * @param array<string, mixed> $row
     */
    private function getTitle(string $table, array $row): string
    {
        return trim((string)BackendUtility::getRecordTitle($table, $row));
    }

    private function getBackendUser(): ?BackendUserAuthentication
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        return $backendUser instanceof BackendUserAuthentication ? $backendUser : null;
    }
}
