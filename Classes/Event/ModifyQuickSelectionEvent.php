<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Event;

/**
 * Dispatched after the records of the quick selection have been collected. Listeners may remove,
 * reorder or add records. The result is the base for everything the editor sees: the position
 * ("3 / 12"), the previous/next buttons, the list and its filter.
 *
 * Without the current record in the list there is no quick selection for it, neither position nor
 * buttons; the same applies if no other record is left.
 */
final class ModifyQuickSelectionEvent
{
    /**
     * @param list<array{uid: int, hidden: bool, depth: int, recordType: string}> $records
     * @param array<string, mixed> $currentRecord
     */
    public function __construct(
        private array $records,
        private readonly string $table,
        private readonly int $currentUid,
        private readonly array $currentRecord,
        private readonly string $module,
    ) {}

    /**
     * The records in the order of the list, the current one included:
     *
     * - uid: the live uid
     * - hidden: hidden, start time in the future or end time in the past
     * - depth: nesting level in grids (only with the user setting "include the content of grids")
     * - recordType: value of the TCA type field, e.g. the CType of a content element; empty if
     *   the table has no record types
     *
     * @return list<array{uid: int, hidden: bool, depth: int, recordType: string}>
     */
    public function getRecords(): array
    {
        return $this->records;
    }

    /**
     * The keys do not matter, so the result of array_filter() can be passed as it is.
     *
     * @param array<array{uid: int, hidden: bool, depth: int, recordType: string}> $records
     */
    public function setRecords(array $records): void
    {
        $this->records = array_values($records);
    }

    public function getTable(): string
    {
        return $this->table;
    }

    /**
     * The live uid of the record that is open in the edit form
     */
    public function getCurrentUid(): int
    {
        return $this->currentUid;
    }

    /**
     * The database row of the record that is open in the edit form, with workspace overlay
     *
     * @return array<string, mixed>
     */
    public function getCurrentRecord(): array
    {
        return $this->currentRecord;
    }

    /**
     * The module the editing was started from, e.g. "web_layout"; may be empty
     */
    public function getModule(): string
    {
        return $this->module;
    }
}
