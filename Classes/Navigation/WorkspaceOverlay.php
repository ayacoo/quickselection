<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Navigation;

use TYPO3\CMS\Backend\Utility\BackendUtility;

/**
 * Workspace overlay for many records of a table. BackendUtility::workspaceOL() needs a query per
 * record, also for records without a version in the workspace. Here one query finds the records
 * with a version first, and only those are overlaid.
 */
final readonly class WorkspaceOverlay
{
    /**
     * @param list<array<string, mixed>> $rows with the fields uid, pid, t3ver_oid and t3ver_state
     *        if the table is workspace aware
     * @param bool $unsetMovePointers leave out the live rows of records moved in the workspace
     * @return list<array<string, mixed>>
     */
    public function apply(string $table, array $rows, int $workspace, bool $unsetMovePointers = false): array
    {
        $versions = BackendUtility::getPossibleWorkspaceVersionIdsOfLiveRecordIds(
            $table,
            array_map(intval(...), array_column($rows, 'uid')),
            $workspace
        );
        if ($versions === []) {
            return $rows;
        }
        $result = [];
        foreach ($rows as $row) {
            if (isset($versions[(int)$row['uid']])) {
                BackendUtility::workspaceOL($table, $row, $workspace, $unsetMovePointers);
            }
            if (is_array($row)) {
                $result[] = $row;
            }
        }
        return $result;
    }
}
