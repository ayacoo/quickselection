<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Controller;

use Ayacoo\Quickselection\Navigation\RecordNavigationResolver;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * AJAX endpoint for the quick selection: loaded only when the editor opens it,
 * so the edit form stays fast for folders with many records.
 *
 * Parameter "search": filter of the quick selection for long lists (more siblings than
 * RecordNavigationResolver::LIST_LIMIT), see RecordNavigationResolver::getQuickSelection().
 */
#[AsController]
final readonly class QuickSelectionController
{
    public function __construct(
        private RecordNavigationResolver $resolver,
    ) {}

    public function itemsAction(ServerRequestInterface $request): ResponseInterface
    {
        $queryParams = $request->getQueryParams();
        $table = $queryParams['table'] ?? '';
        $uid = $queryParams['uid'] ?? 0;
        $module = $queryParams['module'] ?? '';
        $search = $queryParams['search'] ?? '';
        if (is_array($table) || is_array($module) || is_array($search) || !MathUtility::canBeInterpretedAsInteger($uid)) {
            return $this->createDeniedResponse();
        }
        $quickSelection = $this->resolver->getQuickSelection((string)$table, (int)$uid, (string)$module, (string)$search);
        return $quickSelection === null ? $this->createDeniedResponse() : new JsonResponse($quickSelection);
    }

    /**
     * Invalid parameters, unknown record or no access to it, its page or its table: always the
     * same response, so it does not tell whether a record exists.
     */
    private function createDeniedResponse(): ResponseInterface
    {
        return new JsonResponse(['items' => []], 403);
    }
}
