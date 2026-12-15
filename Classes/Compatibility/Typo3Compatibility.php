<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Compatibility;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Template\Components\Buttons\GenericButton;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Schema\Capability\LabelCapability;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The differences between TYPO3 v13.4 and v14.3 in one place: each method uses the v14 API
 * if available and the v13 equivalent otherwise. Remove it once v13 is no longer supported.
 *
 * @internal
 */
final class Typo3Compatibility
{
    private const DEFAULT_TITLE_LENGTH = 50;

    /**
     * Crops a title to the "titleLen" of the backend user settings.
     * v14: BackendUtility::cropToTitleLength(), v13: the same with fixed_lgd_cs().
     */
    public static function cropToTitleLength(string $title): string
    {
        if (method_exists(BackendUtility::class, 'cropToTitleLength')) {
            return BackendUtility::cropToTitleLength($title);
        }
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        $titleLength = $backendUser instanceof BackendUserAuthentication ? (int)($backendUser->uc['titleLen'] ?? 0) : 0;
        return GeneralUtility::fixed_lgd_cs($title, $titleLength > 0 ? $titleLength : self::DEFAULT_TITLE_LENGTH);
    }

    /**
     * Record internals (language, authMode, editlock, hooks) allow editing.
     * v14: checkRecordEditAccess(), v13: recordEditAccessInternals().
     *
     * @param array<string, mixed> $row
     */
    public static function isRecordEditable(BackendUserAuthentication $backendUser, string $table, array $row): bool
    {
        if (method_exists($backendUser, 'checkRecordEditAccess')) {
            return $backendUser->checkRecordEditAccess($table, $row)->isAllowed;
        }
        return $backendUser->recordEditAccessInternals($table, $row);
    }

    /**
     * A user setting (checkbox) is enabled.
     * v14: UserSettings object (be_users.user_settings), v13: the "uc" array.
     */
    public static function isUserSettingEnabled(BackendUserAuthentication $backendUser, string $name): bool
    {
        if (method_exists($backendUser, 'getUserSettings')) {
            $userSettings = $backendUser->getUserSettings();
            return $userSettings->has($name) && (bool)$userSettings->get($name);
        }
        return (bool)($backendUser->uc[$name] ?? false);
    }

    /**
     * Icon identifier of a table (record icon without a record).
     * v14: mapRecordTypeToIconIdentifier() requires the schema, v13 has no such parameter and
     * ignores the additional argument.
     */
    public static function getTableIconIdentifier(IconFactory $iconFactory, TcaSchema $schema): string
    {
        return $iconFactory->mapRecordTypeToIconIdentifier($schema->getName(), [], $schema);
    }

    /**
     * Fields the record title is built from, including those of all record types.
     * v14: getLabelFieldNamesOfAllRecordTypes() (record types may define own labels),
     * v13: getAllLabelFieldNames() (one label for all record types).
     *
     * @return string[]
     */
    public static function getLabelFieldNames(LabelCapability $labelCapability): array
    {
        if (method_exists($labelCapability, 'getLabelFieldNamesOfAllRecordTypes')) {
            return $labelCapability->getLabelFieldNamesOfAllRecordTypes();
        }
        return $labelCapability->getAllLabelFieldNames();
    }

    /**
     * The request of the button bar event. v14: getRequest(), v13: the global request.
     */
    public static function getRequest(ModifyButtonBarEvent $event): ?ServerRequestInterface
    {
        if (method_exists($event, 'getRequest')) {
            return $event->getRequest();
        }
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        return $request instanceof ServerRequestInterface ? $request : null;
    }

    /**
     * A generic doc header button. v14 creates it via ComponentFactory::createGenericButton(),
     * which does the same; that factory does not exist in v13.
     */
    public static function createGenericButton(): GenericButton
    {
        return GeneralUtility::makeInstance(GenericButton::class);
    }

    /**
     * v14: GenericButton::setDisabled(), v13: the "disabled" attribute.
     */
    public static function disableButton(GenericButton $button): GenericButton
    {
        if (method_exists($button, 'setDisabled')) {
            return $button->setDisabled(true);
        }
        return $button->setAttributes(['disabled' => 'disabled']);
    }
}
