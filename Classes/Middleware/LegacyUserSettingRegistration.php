<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Middleware;

use Ayacoo\Quickselection\Navigation\SiblingFinder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * TYPO3 v13 only: adds the user setting "include the content of grids" to the user settings.
 *
 * In v13 EXT:setup defines $GLOBALS['TYPO3_USER_SETTINGS'] in its ext_tables.php, so the setting
 * can only be added afterwards. The ext_tables.php files are loaded by the middleware
 * "typo3/cms-backend/backend-routing", this one runs after it. An own ext_tables.php is avoided
 * on purpose: it is deprecated in v14.3. In v14 the setting comes from
 * Configuration/TCA/Overrides/be_users.php and this middleware does nothing.
 */
final readonly class LegacyUserSettingRegistration implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $name = SiblingFinder::USER_SETTING_GRID_CONTENT;
        if (!method_exists(ExtensionManagementUtility::class, 'addUserSetting')
            && is_array($GLOBALS['TYPO3_USER_SETTINGS']['columns'] ?? null)
            && !isset($GLOBALS['TYPO3_USER_SETTINGS']['columns'][$name])
            && ExtensionManagementUtility::isLoaded('container')
        ) {
            $GLOBALS['TYPO3_USER_SETTINGS']['columns'][$name] = [
                'type' => 'check',
                'label' => 'LLL:EXT:quickselection/Resources/Private/Language/locallang.xlf:userSettings.includeGridContent',
            ];
            ExtensionManagementUtility::addFieldsToUserSettings($name, 'after:titleLen');
        }
        return $handler->handle($request);
    }
}
