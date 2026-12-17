<?php

namespace App\Api\Console\Controller;

use Hyvor\Internal\CloudApi\Scope\RelayScope;
use Hyvor\Internal\CloudApi\ConsoleApiAuth\ScopeRequired;
use App\Api\Console\Input\GetSuppressionsInput;
use App\Api\Console\Object\SuppressionObject;
use App\Entity\Project;
use App\Entity\Suppression;
use App\Service\Suppression\SuppressionService;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

class SuppressionsController extends AbstractController
{
    public function __construct(
        private SuppressionService $suppressionService
    ) {
    }

    #[Route('/suppressions', methods: 'GET')]
    #[ScopeRequired(RelayScope::SUPPRESSIONS_READ)]
    #[OA\Get(
        summary: 'Get all suppressions',
        description: 'Returns suppressed email addresses for the project.'
    )]
    #[OA\Response(
        response: 200,
        description: 'List of suppressions',
        content: new OA\JsonContent(
            type: 'array',
            items: new OA\Items(ref: new Model(type: SuppressionObject::class))
        )
    )]
    public function list(Project $project, #[MapQueryString] GetSuppressionsInput $input): JsonResponse
    {
        $suppressions = $this
            ->suppressionService
            ->getSuppressionsForProject($project, $input->email, $input->reason, $input->limit, $input->offset)
            ->map(fn($suppresion) => new SuppressionObject($suppresion));

        return $this->json($suppressions);
    }

    #[Route('/suppressions/{id}', methods: 'DELETE')]
    #[ScopeRequired(RelayScope::SUPPRESSIONS_WRITE)]
    #[OA\Delete(
        summary: 'Delete a suppression',
        description: 'Removes an email address from the project suppressions list.'
    )]
    #[OA\Response(
        response: 200,
        description: 'Returns an empty object on success.',
        content: new OA\JsonContent()
    )]
    public function delete(Suppression $suppression): JsonResponse
    {
        $this->suppressionService->deleteSuppression($suppression);

        return $this->json([]);
    }
}
