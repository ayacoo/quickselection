# Quick Selection

Quick selection for the TYPO3 record edit form (TYPO3 v13.4 and v14.3), so editors can jump to another record
of the same column or folder without going back to the page or list module: `‹  3 / 12  ›`. A click on
the position opens the list of all records, the previous/next buttons open the neighbour; their tooltips
show the title of the target record.

The quick selection appears in both edit views:

- **Full edit form** (`record_edit`): on the right of the doc header.
- **Side panel of the page module** (`record_edit_contextual`, the default when clicking the pencil
  of a content element in TYPO3 v14): next to "Save" / "Close". The panel stays open while navigating.
  TYPO3 v13 has no side panel, there the quick selection is in the full edit form only.

## The list

A click on the position (`3 / 12`) opens a list of all records of the column or folder, each as
`Title [UID]` with its record icon:

- the title is cropped to the "Maximum title length" of the user settings (`titleLen`), like other
  record titles in the backend; tooltip and filter use the full title
- the current record is highlighted and scrolled into view, hidden records are shown in italics
  with the hidden overlay icon, records without edit permission are disabled
- the list has a limited height and scrolls; from 11 entries on a filter field (title or UID) is shown,
  `Enter` opens the first match, `↓` moves into the list, `Esc` closes it
- the entries are loaded via AJAX only when the list is opened, so the edit form stays fast for
  folders with many records
- unsaved changes trigger the same dialog as the buttons

![Opened quick selection in the edit form of a grid: a filter field and the list of the content elements, the content of the nested grids is indented](Resources/Public/Images/quickselection-grid.png)

*The opened quick selection on a page with nested grids (EXT:container), with the user setting "Quick
selection: include the content of grids"*

### Long lists

Up to 200 records the list is complete and the filter works in the browser, without a request.
With more records (e.g. a news folder with thousands of news):

- the list shows the 200 records around the current one, the current record in the middle (at the
  start or end of the folder the first or last 200); lines at the top and bottom tell how many records
  are not shown ("Not shown before: 199 – use the filter")
- the filter ("Filter all 5,000 records by title or UID") searches all records of the column or folder
  on the server, 300 ms after the last key stroke; same rule as in the browser (`Title [UID]` contains
  the term, case-insensitive). A newer search cancels the running one, `Enter` opens the first match
  even if the search has not finished yet. Of many matches the first 200 are listed, with a hint to
  refine the filter
- clearing the filter shows the 200 records around the current one again
- the search only fetches the fields of the record title (label fields of all record types, type
  field, workspace fields); with a `label_userFunc` all fields, as the function may use any of them

There is no paging or "load more": the filter finds every record, and paging would break the filter,
the keyboard navigation and the current record in the middle of the list.

The edit permission of the listed records needs the page of the record; it is fetched once per request,
as the records of a folder share their page.

## Keyboard shortcuts

| Shortcut              | Action          |
|-----------------------|-----------------|
| `Alt` + `Page Up`     | Previous record |
| `Alt` + `Page Down`   | Next record     |

The shortcuts also work while typing in a field or in the rich text editor; the field is left first, so
unsaved changes are detected and the dialog below appears. On Mac use `Option` (`fn` + `Option` + `↑`/`↓`
on keyboards without Page Up/Down keys).

## Which records are neighbours?

| Table          | Siblings                                                                                       | Order                                 |
|----------------|------------------------------------------------------------------------------------------------|---------------------------------------|
| `tt_content`   | same page, same column (`colPos`), same container column (EXT:container/gridelements if installed), same language | `sorting` (as in the page module) |
| other enabled tables (`pages`, news, …) | same page/folder, same language                                       | TCA `sortby`, otherwise `default_sortby` (as in the list module) |

- **Content of grids** (EXT:container): with the user setting "Quick selection: include the content of
  grids" (User Settings > Personalization, off by default) the list and previous/next cover the whole
  column of the outermost grid, in the order of the page module: each grid is followed by the elements
  of its columns (columns in the order of the grid configuration), nested grids likewise. In the list
  these elements are indented by their nesting level. Elements of a hidden grid are left out with the grid
  unless "Show hidden content elements" is active. Without the setting only the elements of the same grid
  column are siblings.
- **Hidden records** (hidden flag, start time in the future, end time in the past): for content elements
  the switch "Show hidden content elements" of the page module applies. In a workspace and when the
  editing was started in the list module, hidden records always count. The open record always counts.
- **Permissions**: position and list only exist if the quick selection is enabled for the table (see
  [Configuration](#configuration)) and the user may see the page/folder (page permission "show"), the
  language and modify the table. For the `pages` table, the user must also be able to see the page
  itself, and sibling pages the user cannot see are left out. Previous/next skip records the user
  may not edit; in the quick selection they are disabled.
  "Editable" uses the same checks as the edit form: language, authMode (e.g. allowed content types),
  editlock, page permission "edit content", workspace (versioning, stage). For the `pages` table: page
  permission "edit page" (for translations that of the page in the default language) and the allowed
  page types.
- **Workspaces** are handled like the page module does: workspace versions (also their sorting and
  column) are used, records moved into the page count, records deleted or moved away in the workspace
  do not.
- **Own rules**: extensions can change the records with an event, see
  [Modify the list with an event](#modify-the-list-with-an-event).
- The buttons only appear when exactly one existing record is open (not for new records or multi-record editing).
- "Close" still leads back to where the editing started (the `returnUrl` is passed on).

## Unsaved changes

Without changes the button opens the other record directly. With unsaved changes a dialog offers
**Cancel**, **Discard changes** and **Save and continue** (save is not offered while a field has a validation error).

- Full edit form: "Save and continue" uses the core "Save and close" action with the target record as return URL.
- Side panel: the record is saved with the core "Save" action; only if saving succeeded the target record is opened.
  The page module is refreshed when the panel is closed, as after a regular save.

## Configuration

Content elements (`tt_content`) always get the quick selection, for every backend user.

Further tables are enabled per backend user group or backend user, in the field "Quick selection:
further tables" (`tx_quickselection_tables`):

- **Backend user groups**: tab "Record Permissions", below the languages
- **Backend users**: tab "Record Permissions" for editors, tab "Options" for administrators (they too
  only get `tt_content` unless further tables are enabled for them)

The field lists all tables an editor can be given access to, like the core table permissions:
"admin only" and read-only tables, tables hidden in the backend (`hideTable`, e.g. file references
and other inline child records) and `tt_content` itself are left out. The tables of the user record
and of all its groups (subgroups included) are combined. The table permissions of the user still
apply: a table is only offered if the user may modify it. The records of other tables are ordered by
TCA `sortby` or `default_sortby` within their page/folder (see above).

The extension configuration `allowedTables` of version 0.1 no longer exists; enable the tables in the
groups instead.

User setting `quickselectionIncludeGridContent` (only with EXT:container, off by default): include the
content of grids, see above.

## Modify the list with an event

The PSR-14 event `Ayacoo\Quickselection\Event\ModifyQuickSelectionEvent` gives access to the records of
the quick selection. A listener can remove, reorder or add records. The position (`3 / 12`), the
previous/next buttons, the list and its filter all use the modified records.

### Example: hide all elements of the CType "text"

```php
<?php
// EXT:my_extension/Classes/EventListener/HideTextElements.php

declare(strict_types=1);

namespace Vendor\MyExtension\EventListener;

use Ayacoo\Quickselection\Event\ModifyQuickSelectionEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

final readonly class HideTextElements
{
    #[AsEventListener('my-extension/hide-text-elements')]
    public function __invoke(ModifyQuickSelectionEvent $event): void
    {
        if ($event->getTable() !== 'tt_content') {
            return;
        }
        $event->setRecords(array_filter(
            $event->getRecords(),
            static fn(array $record): bool => $record['recordType'] !== 'text'
                || $record['uid'] === $event->getCurrentUid()
        ));
    }
}
```

The second condition keeps the open element in the list, even if it is a text element itself. Without
it, text elements have no quick selection at all: the position and the buttons need the open
record in the list.

The attribute `AsEventListener` needs `autoconfigure: true` in the `Configuration/Services.yaml` of your
extension:

```yaml
services:
  _defaults:
    autowire: true
    autoconfigure: true
    public: false

  Vendor\MyExtension\:
    resource: '../Classes/*'
```

Flush all caches afterwards (`vendor/bin/typo3 cache:flush`).

### Methods

| Method | Description |
|--------|-------------|
| `getRecords()` | The records in the order of the list, the open one included (see below) |
| `setRecords(array $records)` | Sets the modified records; the array keys do not matter |
| `getTable()` | Table of the records, e.g. `tt_content` |
| `getCurrentUid()` | Live uid of the open record |
| `getCurrentRecord()` | Database row of the open record (with workspace overlay), e.g. to check `pid` or `colPos` |
| `getModule()` | Module the editing was started from, e.g. `web_layout`; may be empty |

Each record is an array with these keys:

| Key | Type | Description |
|-----|------|-------------|
| `uid` | `int` | Live uid |
| `hidden` | `bool` | Hidden, start time in the future or end time in the past |
| `depth` | `int` | Nesting level in grids, `0` without the user setting for grid content |
| `recordType` | `string` | Value of the TCA type field, e.g. the `CType`; empty if the table has no record types |

### Notes

- The event is dispatched when the edit form is opened and for each request of the list or its server-side
  filter, always with all records of the column or folder. Keep listeners fast, and fetch further fields
  with one query for all uids instead of one query per record.
- Removing a grid does not remove its content; with the user setting for grid content these elements stay
  in the list.
- Added records need all four keys and must belong to the same table. Records the user may not edit are
  disabled (for editors also records of another workspace and on the root level), but their title is
  shown; **check the read access in the listener**.
- Only for `pages`, added pages an editor cannot see are removed after the event: without the page
  permission "show", outside of the webmounts, in a language that is not allowed or of another workspace.

## Installation

```bash
composer require ayacoo/quickselection
```

## TYPO3 v13 and v14

The extension supports TYPO3 v13.4 and v14.3. The differences are handled in
`Classes/Compatibility/Typo3Compatibility.php` (v14 API if available, otherwise the v13 equivalent),
so v13 support can be removed in one place later:

| Topic | TYPO3 v14 | TYPO3 v13 |
|-------|-----------|-----------|
| Edit views | full edit form and side panel of the page module | full edit form only |
| Table icon in the table selection (`be_groups`/`be_users`) | `mapRecordTypeToIconIdentifier()` with the schema | `mapRecordTypeToIconIdentifier()` without it |
| Title fields for the search of long lists | `getLabelFieldNamesOfAllRecordTypes()` (labels per record type) | `getAllLabelFieldNames()` |
| Title length (`titleLen`) | `BackendUtility::cropToTitleLength()` | `fixed_lgd_cs()` with `uc['titleLen']` |
| Edit access of a record | `checkRecordEditAccess()` | `recordEditAccessInternals()` |
| Doc header buttons | `ModifyButtonBarEvent::getRequest()`, `GenericButton::setDisabled()` | global request, `disabled` attribute |
| User setting "include the content of grids" | `Configuration/TCA/Overrides/be_users.php` (`addUserSetting()`), read via `getUserSettings()` | `$GLOBALS['TYPO3_USER_SETTINGS']`, added by the middleware `LegacyUserSettingRegistration` after the `ext_tables.php` files (no own `ext_tables.php`, it is deprecated in v14.3), read from `uc` |
| Dropdown of the quick selection | native popover (`beforetoggle`/`toggle`) | Bootstrap (`show.bs.dropdown`/`shown.bs.dropdown`) |

## Related issues on TYPO3 Forge

- [Feature #23915: (save and) edit next / previous record](https://forge.typo3.org/issues/23915): the request
  to step to the next or previous record from the edit form, without going back to the list module (rejected for
  the TYPO3 core)

## Tests

Unit tests are in `Tests/Unit`, functional tests in `Tests/Functional`. With Docker or Podman, for TYPO3 v14
(`-t 13` installs v13.4 instead):

```bash
Build/Scripts/runTests.sh -s composerInstallHighest -t 14 -p 8.3
Build/Scripts/runTests.sh -s unit -p 8.3
Build/Scripts/runTests.sh -s functional -p 8.3
```

The functional tests use SQLite by default; `-d mariadb`, `-d mysql` or `-d postgres` select another database,
`-h` shows all options. Without containers (or within DDEV), in the folder of the extension:

```bash
composer install
composer ci:tests
```

## Release

Build the package for the TER from a Git tag, not from the working directory: after running the tests,
`.Build` contains test instances with their `settings.php` and databases. `git archive` only packs committed
files and leaves out the tests and build files (see `.gitattributes`):

```bash
git archive --format=zip --output=../quickselection_1.0.0.zip 1.0.0
```
