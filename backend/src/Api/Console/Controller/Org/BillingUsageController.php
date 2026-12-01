<?php

namespace App\Api\Console\Controller\Org;

use App\Service\Cloud\Billing\UsageService;
use Hyvor\Internal\Billing\BillingInterface;
use Hyvor\Internal\Billing\License\RelayLicense;
use Hyvor\Internal\CloudApi\ConsoleApiAuth\ConsoleAuthResults;
use Hyvor\Internal\CloudApi\ConsoleApiAuth\OrgEndpoint;
use Hyvor\Internal\InternalConfig;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class BillingUsageController extends AbstractController
{
    public function __construct(
        private UsageService $usageService,
        private BillingInterface $billing,
        private InternalConfig $internalConfig,
    ) {}

    #[Route('/billing/usage', methods: 'GET')]
    #[OrgEndpoint]
    public function usage(ConsoleAuthResults $consoleAuth): JsonResponse
    {
        if (!$this->internalConfig->getDeployment()->isCloud()) {
            throw new NotFoundHttpException('Billing is only available on cloud deployments.');
        }

        $organizationId = $consoleAuth->getOrganizationId();
        $license = $this->billing->license($organizationId)->license;
        $relayLicense = $license instanceof RelayLicense ? $license : RelayLicense::trial();

        $usage = $this->usageService->getUsage($organizationId);

        return $this->json([
            'emails' => ['used' => $usage['emails'], 'limit' => $relayLicense->emails],
            'projects' => ['used' => $usage['projects'], 'limit' => $relayLicense->projects],
            'domains' => ['used' => $usage['domains'], 'limit' => $relayLicense->domains],
        ]);
    }
}
