<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Controller;

use Ayacoo\Quickselection\Navigation\RecordNavigationResolver;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Core\Http\JsonResponse;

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
        $quickSelection = $this->resolver->getQuickSelection(
            (string)($queryParams['table'] ?? ''),
            (int)($queryParams['uid'] ?? 0),
            (string)($queryParams['module'] ?? ''),
            (string)($queryParams['search'] ?? '')
        );
        if ($quickSelection === null) {
            // Unknown record or no access to it, its page or its table
            return new JsonResponse(['items' => []], 403);
        }
        return new JsonResponse($quickSelection);
    }
}
