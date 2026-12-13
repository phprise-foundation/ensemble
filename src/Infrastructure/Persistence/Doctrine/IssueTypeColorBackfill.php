<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Kanban\IssueTypeColor;
use App\Domain\Kanban\IssueTypePalette;
use Doctrine\DBAL\Connection;

/** @psalm-api */
final readonly class IssueTypeColorBackfill
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, workflow_id, color FROM issue_types ORDER BY workflow_id, position, name, id',
        );
        $used = [];
        foreach ($rows as $row) {
            $workflowId = (string) $row['workflow_id'];
            $used[$workflowId] = $this->fill($row, $used[$workflowId] ?? []);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param list<IssueTypeColor> $used
     * @return list<IssueTypeColor>
     */
    private function fill(array $row, array $used): array
    {
        $color = $row['color'];
        if ($color !== null && $color !== '') {
            $used[] = new IssueTypeColor((string) $color);

            return $used;
        }

        $assigned = IssueTypePalette::next($used);
        $this->connection->executeStatement(
            'UPDATE issue_types SET color = :color WHERE id = :id',
            ['color' => $assigned->value(), 'id' => (string) $row['id']],
        );
        $used[] = $assigned;

        return $used;
    }
}
