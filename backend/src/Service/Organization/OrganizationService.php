<?php

namespace App\Service\Organization;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Relay does not store organizations; they live in HYVOR core.
 * Organizations are discovered through the ids referenced by projects
 * (and by send pauses, so that a paused organization without projects is still listed).
 */
class OrganizationService
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {}

    /**
     * Distinct organization ids, ordered by id descending.
     * Paginated via a cursor ($beforeId) since there could be thousands of organizations.
     *
     * @return int[]
     */
    public function getOrganizationIds(int $limit, ?int $beforeId = null, bool $sendPausedOnly = false): array
    {
        $source = $sendPausedOnly
            ? 'SELECT organization_id FROM organization_send_pauses'
            : <<<SQL
                SELECT organization_id FROM projects WHERE organization_id IS NOT NULL
                UNION
                SELECT organization_id FROM organization_send_pauses
            SQL;

        $params = ['limit' => $limit];
        $where = '';
        if ($beforeId !== null) {
            $where = 'WHERE organization_id < :beforeId';
            $params['beforeId'] = $beforeId;
        }

        /** @var list<int|string> $ids */
        $ids = $this->em->getConnection()->fetchFirstColumn(
            <<<SQL
            SELECT DISTINCT organization_id FROM ($source) AS orgs
            $where
            ORDER BY organization_id DESC
            LIMIT :limit
            SQL,
            $params,
        );

        return array_map(fn(int|string $id) => (int)$id, $ids);
    }

    /**
     * @param int[] $organizationIds
     * @return array<int, int> project counts indexed by organization id
     */
    public function getProjectCounts(array $organizationIds): array
    {
        if ($organizationIds === []) {
            return [];
        }

        /** @var array<int|string, int|string> $rows */
        $rows = $this->em->getConnection()->fetchAllKeyValue(
            'SELECT organization_id, COUNT(*) FROM projects WHERE organization_id IN (:ids) GROUP BY organization_id',
            ['ids' => array_values($organizationIds)],
            ['ids' => ArrayParameterType::INTEGER],
        );

        $counts = [];
        foreach ($rows as $orgId => $count) {
            $counts[(int)$orgId] = (int)$count;
        }
        return $counts;
    }
}
