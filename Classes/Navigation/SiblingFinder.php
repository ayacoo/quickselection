<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Navigation;

use Ayacoo\Quickselection\Compatibility\Typo3Compatibility;
use B13\Container\Tca\Registry as ContainerRegistry;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryHelper;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Schema\Capability\ScalarCapability;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Versioning\VersionState;

/**
 * Finds the siblings of a record in the order and with the visibility the backend shows them:
 *
 * - tt_content: same page, same column (colPos) and same container column, ordered by "sorting",
 *   hidden elements only if "Show hidden content elements" is active in the page module
 * - tt_content with the user setting "include the content of grids" (EXT:container): the column
 *   of the outermost grid, each grid followed by its content elements (see findWithGridContent())
 * - any other table: same page/folder, ordered by TCA "sortby" or "default_sortby", all records
 *   (the list module has no switch for hidden records)
 *
 * Always only records of the same language. Workspaces are handled like the page module does:
 * workspace versions are overlaid, records moved into the page are included, records deleted or
 * moved away in the workspace are left out.
 */
final readonly class SiblingFinder
{
    /**
     * User setting (v14: be_users.user_settings, v13: uc): include the content elements of grids (EXT:container)
     */
    public const USER_SETTING_GRID_CONTENT = 'quickselectionIncludeGridContent';

    /**
     * Additional fields that must match for records to count as siblings. Fields that
     * do not exist in the TCA of the installation (e.g. no EXT:container) are ignored.
     */
    private const SIBLING_FIELDS = [
        'tt_content' => ['colPos', 'tx_container_parent', 'tx_gridelements_container', 'tx_gridelements_columns'],
    ];

    private const PAGE_MODULE = 'web_layout';

    private const CONTAINER_PARENT_FIELD = 'tx_container_parent';

    public function __construct(
        private ConnectionPool $connectionPool,
        private WorkspaceOverlay $workspaceOverlay,
    ) {}

    /**
     * @param array<string, mixed> $currentRecord the record (workspace overlay applied)
     * @param int $currentUid the live uid of the record, it is always part of the result
     * @param string $module the module the editing was started from ("module" parameter)
     * @return list<array{uid: int, hidden: bool, depth: int, recordType: string}> uid is the live uid, usable in edit links;
     *         depth is the nesting level in grids (0 = not in a grid or grid content not included);
     *         recordType is the value of the TCA type field, e.g. the CType ('' without record types)
     */
    public function find(TcaSchema $schema, array $currentRecord, int $currentUid, string $module): array
    {
        $matchFields = $this->getMatchFields($schema);
        $orderings = $this->getOrderings($schema);
        $hiddenFields = $this->getHiddenFields($schema);
        $showHidden = $this->showHiddenRecords($schema->getName(), $module);
        $containerRegistry = $this->getContainerRegistry($schema);
        $translationParentField = $this->getTranslationParentField($schema);
        $recordTypeField = $this->getRecordTypeField($schema);
        $additionalFields = array_filter([
            $recordTypeField,
            ...($containerRegistry !== null ? ['CType', $translationParentField] : []),
        ]);
        $pid = (int)$currentRecord['pid'];

        $rows = [];
        foreach ($this->fetchRows($schema, $pid, [...$matchFields, ...$additionalFields], $orderings, $hiddenFields) as $row) {
            $uid = (int)($row['t3ver_oid'] ?? 0) > 0 ? (int)$row['t3ver_oid'] : (int)$row['uid'];
            if ((int)$row['pid'] !== $pid) {
                continue;
            }
            $row['_uid'] = $uid;
            $row['_hidden'] = $this->isHidden($row, $hiddenFields);
            $row['_recordType'] = $recordTypeField !== null ? (string)($row[$recordTypeField] ?? '') : '';
            $rows[$uid] = $row;
        }

        if ($containerRegistry !== null) {
            $languageField = $schema->isLanguageAware()
                ? $schema->getCapability(TcaSchemaCapability::Language)->getLanguageField()->getName()
                : null;
            $rowsInLanguage = $languageField === null ? $rows : array_filter(
                $rows,
                static fn(array $row): bool => (string)($row[$languageField] ?? '') === (string)($currentRecord[$languageField] ?? '')
            );
            $siblings = $this->findWithGridContent($containerRegistry, $rowsInLanguage, $currentUid, $translationParentField, $orderings, $showHidden);
            if ($siblings !== null) {
                return $siblings;
            }
        }

        $siblings = [];
        foreach ($rows as $uid => $row) {
            foreach ($matchFields as $field) {
                if ((string)($row[$field] ?? '') !== (string)($currentRecord[$field] ?? '')) {
                    continue 2;
                }
            }
            if ($row['_hidden'] && !$showHidden && $uid !== $currentUid) {
                continue;
            }
            $siblings[] = $row;
        }

        usort($siblings, fn(array $a, array $b): int => $this->compare($a, $b, $orderings));

        return array_map(
            static fn(array $row): array => [
                'uid' => $row['_uid'],
                'hidden' => $row['_hidden'],
                'depth' => 0,
                'recordType' => $row['_recordType'],
            ],
            $siblings
        );
    }

    /**
     * Siblings including the content of grids (EXT:container), in the order of the page module:
     * the column of the outermost grid of the current record, each grid followed by the elements
     * of its columns (in the order of the grid configuration), depth first. Elements of a hidden
     * grid are left out like the grid itself, unless the current record is inside it.
     *
     * @param array<int, array<string, mixed>> $rows records of the page in the language of the
     *        current record, indexed by live uid, with "_uid", "_hidden" and "_recordType"
     * @param list<array{0: string, 1: string}> $orderings
     * @return list<array{uid: int, hidden: bool, depth: int, recordType: string}>|null null if the current record is not
     *         part of the grid structure (e.g. in a column the grid does not have)
     */
    private function findWithGridContent(
        ContainerRegistry $containerRegistry,
        array $rows,
        int $currentUid,
        ?string $translationParentField,
        array $orderings,
        bool $showHidden
    ): ?array {
        $current = $rows[$currentUid] ?? null;
        if ($current === null) {
            return null;
        }

        // Elements per grid and column. Translated children in connected mode refer to the
        // grid in the default language, so a grid is looked up by its uid and its origin.
        $columns = [];
        $rowsByTranslationParent = [];
        foreach ($rows as $row) {
            $columns[(int)($row[self::CONTAINER_PARENT_FIELD] ?? 0) . ':' . (int)$row['colPos']][] = $row;
            if ($translationParentField !== null && (int)($row[$translationParentField] ?? 0) > 0) {
                $rowsByTranslationParent[(int)$row[$translationParentField]] = $row;
            }
        }
        foreach ($columns as $key => $columnRows) {
            usort($columnRows, fn(array $a, array $b): int => $this->compare($a, $b, $orderings));
            $columns[$key] = $columnRows;
        }

        // The grids around the current record, up to the outermost one
        $ancestors = [];
        $outermost = $current;
        while (($parentUid = (int)($outermost[self::CONTAINER_PARENT_FIELD] ?? 0)) > 0) {
            $parent = $rows[$parentUid] ?? $rowsByTranslationParent[$parentUid] ?? null;
            if ($parent === null || isset($ancestors[$parent['_uid']])) {
                // Container not on this page or a loop: no grid structure
                return null;
            }
            $ancestors[$parent['_uid']] = true;
            $outermost = $parent;
        }

        $siblings = [];
        $visited = [];
        $addColumn = function (array $parentUids, int $colPos, int $depth) use (
            &$addColumn,
            &$siblings,
            &$visited,
            $columns,
            $containerRegistry,
            $translationParentField,
            $currentUid,
            $ancestors,
            $showHidden
        ): void {
            foreach (array_unique($parentUids) as $parentUid) {
                foreach ($columns[$parentUid . ':' . $colPos] ?? [] as $row) {
                    $uid = $row['_uid'];
                    if (isset($visited[$uid])) {
                        continue;
                    }
                    $visited[$uid] = true;
                    if ($row['_hidden'] && !$showHidden && $uid !== $currentUid && !isset($ancestors[$uid])) {
                        continue;
                    }
                    $siblings[] = [
                        'uid' => $uid,
                        'hidden' => $row['_hidden'],
                        'depth' => $depth,
                        'recordType' => $row['_recordType'],
                    ];
                    $cType = (string)($row['CType'] ?? '');
                    if ($cType === '' || !$containerRegistry->isContainerElement($cType)) {
                        continue;
                    }
                    $gridUids = [$uid];
                    if ($translationParentField !== null && (int)($row[$translationParentField] ?? 0) > 0) {
                        $gridUids[] = (int)$row[$translationParentField];
                    }
                    foreach ($containerRegistry->getAllAvailableColumnsColPos($cType) as $childColPos) {
                        $addColumn($gridUids, (int)$childColPos, $depth + 1);
                    }
                }
            }
        };
        $addColumn([0], (int)$outermost['colPos'], 0);

        return in_array($currentUid, array_column($siblings, 'uid'), true) ? $siblings : null;
    }

    /**
     * The container registry, if EXT:container is installed, the table is tt_content and the
     * backend user enabled "include the content of grids" in the user settings.
     */
    private function getContainerRegistry(TcaSchema $schema): ?ContainerRegistry
    {
        if ($schema->getName() !== 'tt_content'
            || !$schema->hasField(self::CONTAINER_PARENT_FIELD)
            || !ExtensionManagementUtility::isLoaded('container')
            || !class_exists(ContainerRegistry::class)
        ) {
            return null;
        }
        $backendUser = $this->getBackendUser();
        if ($backendUser === null || !Typo3Compatibility::isUserSettingEnabled($backendUser, self::USER_SETTING_GRID_CONTENT)) {
            return null;
        }
        return GeneralUtility::makeInstance(ContainerRegistry::class);
    }

    /**
     * The TCA type field, e.g. "CType". Null without record types or if the type is taken from a
     * related record ("field:foreignField").
     */
    private function getRecordTypeField(TcaSchema $schema): ?string
    {
        if (!$schema->supportsSubSchema()) {
            return null;
        }
        $typeInformation = $schema->getSubSchemaTypeInformation();
        return $typeInformation->isPointerToForeignFieldInForeignSchema() || !$schema->hasField($typeInformation->getFieldName())
            ? null
            : $typeInformation->getFieldName();
    }

    private function getTranslationParentField(TcaSchema $schema): ?string
    {
        return $schema->isLanguageAware()
            ? $schema->getCapability(TcaSchemaCapability::Language)->getTranslationOriginPointerField()->getName()
            : null;
    }

    /**
     * Page module: hidden content elements can be switched off ("showHidden"). In a workspace
     * the page module always shows them. The list module ("records") shows all records.
     */
    private function showHiddenRecords(string $table, string $module): bool
    {
        if ($table !== 'tt_content' || ($module !== '' && $module !== self::PAGE_MODULE)) {
            return true;
        }
        $backendUser = $this->getBackendUser();
        if ($backendUser === null || $backendUser->workspace !== 0) {
            return true;
        }
        $moduleData = $backendUser->getModuleData(self::PAGE_MODULE);
        return !is_array($moduleData) || (bool)($moduleData['showHidden'] ?? true);
    }

    /**
     * @param string[] $fields fields needed besides uid, pid, the orderings and the hidden fields
     * @param list<array{0: string, 1: string}> $orderings
     * @param array{disabled: ?string, starttime: ?string, endtime: ?string} $hiddenFields
     * @return iterable<array<string, mixed>>
     */
    private function fetchRows(TcaSchema $schema, int $pid, array $fields, array $orderings, array $hiddenFields): iterable
    {
        $table = $schema->getName();
        $workspace = $this->getBackendUser()?->workspace ?? 0;
        $fields = array_merge(['uid', 'pid'], $fields, array_column($orderings, 0), array_values(array_filter($hiddenFields)));
        if ($schema->isWorkspaceAware()) {
            $fields = array_merge($fields, ['t3ver_oid', 't3ver_wsid', 't3ver_state', 't3ver_stage']);
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class))
            ->add(GeneralUtility::makeInstance(WorkspaceRestriction::class, $workspace));
        $rows = $queryBuilder
            ->select(...array_values(array_unique($fields)))
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAllAssociative();

        // Same as the page module: moved-away records are dropped, delete placeholders too
        foreach ($this->workspaceOverlay->apply($table, $rows, $workspace, true) as $row) {
            if (VersionState::tryFrom((int)($row['t3ver_state'] ?? 0)) !== VersionState::DELETE_PLACEHOLDER) {
                yield $row;
            }
        }
    }

    /**
     * @return string[]
     */
    private function getMatchFields(TcaSchema $schema): array
    {
        $fields = array_filter(
            self::SIBLING_FIELDS[$schema->getName()] ?? [],
            static fn(string $field): bool => $schema->hasField($field)
        );
        if ($schema->isLanguageAware()) {
            $fields[] = $schema->getCapability(TcaSchemaCapability::Language)->getLanguageField()->getName();
        }
        return array_values($fields);
    }

    /**
     * Same order as the page module (sortby) or the list module (default_sortby).
     *
     * @return list<array{0: string, 1: string}>
     */
    private function getOrderings(TcaSchema $schema): array
    {
        if ($schema->hasCapability(TcaSchemaCapability::SortByField)) {
            return [[(string)$schema->getCapability(TcaSchemaCapability::SortByField), 'ASC']];
        }
        if (!$schema->hasCapability(TcaSchemaCapability::DefaultSorting)) {
            return [];
        }
        $defaultSorting = $schema->getCapability(TcaSchemaCapability::DefaultSorting);
        $orderings = [];
        foreach (QueryHelper::parseOrderBy($defaultSorting instanceof ScalarCapability ? (string)$defaultSorting->getValue() : '') as [$fieldName, $direction]) {
            $fieldName = str_contains($fieldName, '.') ? substr($fieldName, strrpos($fieldName, '.') + 1) : $fieldName;
            if ($this->isSortableField($schema, $fieldName)) {
                $orderings[] = [$fieldName, strtoupper((string)$direction) === 'DESC' ? 'DESC' : 'ASC'];
            }
        }
        return $orderings;
    }

    private function isSortableField(TcaSchema $schema, string $fieldName): bool
    {
        if ($fieldName === 'uid' || $fieldName === 'pid' || $schema->hasField($fieldName)) {
            return true;
        }
        foreach ([TcaSchemaCapability::CreatedAt, TcaSchemaCapability::UpdatedAt] as $capability) {
            if ($schema->hasCapability($capability) && (string)$schema->getCapability($capability) === $fieldName) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array{disabled: ?string, starttime: ?string, endtime: ?string}
     */
    private function getHiddenFields(TcaSchema $schema): array
    {
        $field = static fn(TcaSchemaCapability $capability): ?string => $schema->hasCapability($capability)
            ? (string)$schema->getCapability($capability)
            : null;
        return [
            'disabled' => $field(TcaSchemaCapability::RestrictionDisabledField),
            'starttime' => $field(TcaSchemaCapability::RestrictionStartTime),
            'endtime' => $field(TcaSchemaCapability::RestrictionEndTime),
        ];
    }

    /**
     * Same rule as the page module: hidden, start time in the future or end time in the past.
     *
     * @param array<string, mixed> $row
     * @param array{disabled: ?string, starttime: ?string, endtime: ?string} $hiddenFields
     */
    private function isHidden(array $row, array $hiddenFields): bool
    {
        $now = (int)$GLOBALS['EXEC_TIME'];
        return ($hiddenFields['disabled'] !== null && (bool)($row[$hiddenFields['disabled']] ?? false))
            || ($hiddenFields['starttime'] !== null && (int)($row[$hiddenFields['starttime']] ?? 0) > $now)
            || ($hiddenFields['endtime'] !== null && ($endTime = (int)($row[$hiddenFields['endtime']] ?? 0)) !== 0 && $endTime < $now);
    }

    /**
     * Sorting happens after the workspace overlay, as a version may have another position.
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     * @param list<array{0: string, 1: string}> $orderings
     */
    private function compare(array $a, array $b, array $orderings): int
    {
        foreach ($orderings as [$field, $direction]) {
            $valueA = $a[$field] ?? null;
            $valueB = $b[$field] ?? null;
            $result = is_numeric($valueA) && is_numeric($valueB)
                ? $valueA <=> $valueB
                : strnatcasecmp((string)$valueA, (string)$valueB);
            if ($result !== 0) {
                return $direction === 'DESC' ? -$result : $result;
            }
        }
        return $a['_uid'] <=> $b['_uid'];
    }

    private function getBackendUser(): ?BackendUserAuthentication
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        return $backendUser instanceof BackendUserAuthentication ? $backendUser : null;
    }
}
