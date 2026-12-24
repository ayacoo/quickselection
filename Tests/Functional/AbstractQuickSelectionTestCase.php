<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Functional;

use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Page tree and backend users of the functional tests:
 *
 * - page 10 "Content", 11 "Single element", 12 "No access" (editors may not see it), 13 "Read only"
 *   (editors may see it, but not edit its content)
 * - ADMIN: no further tables; EDITOR: further table "pages", content types text and textpic, default
 *   language only; READER: like EDITOR, but may not modify any table; ADMIN_WITH_TABLES: further
 *   tables "pages" and "fe_groups"
 */
abstract class AbstractQuickSelectionTestCase extends FunctionalTestCase
{
    protected const ADMIN = 1;
    protected const EDITOR = 2;
    protected const READER = 3;
    protected const ADMIN_WITH_TABLES = 4;

    protected array $testExtensionsToLoad = ['quickselection'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
    }

    protected function logIn(int $userUid): BackendUserAuthentication
    {
        $backendUser = $this->setUpBackendUser($userUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        return $backendUser;
    }

    /**
     * The switch "Show hidden content elements" of the page module
     */
    protected function setShowHidden(BackendUserAuthentication $backendUser, bool $showHidden): void
    {
        $backendUser->pushModuleData('web_layout', ['showHidden' => $showHidden]);
    }

    /**
     * @template T of object
     * @param class-string<T> $eventClass
     * @param \Closure(T): void $listener
     */
    protected function addEventListener(string $eventClass, \Closure $listener): void
    {
        $identifier = 'quickselection-test-listener';
        $this->getContainer()->set($identifier, $listener);
        $this->get(ListenerProvider::class)->addListener($eventClass, $identifier);
    }
}
