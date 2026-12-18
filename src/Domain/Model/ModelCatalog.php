<?php

declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\ValidationException;

final readonly class ModelCatalog
{
    /** @param array<string, ModelDefinition> $models */
    public function __construct(private ModelId $default, private array $models)
    {
        if (! isset($models[$default->value()])) {
            throw new ValidationException(
                'models',
                sprintf('The default model "%s" is not in the catalog.', $default->value()),
            );
        }
    }

    public function defaultId(): ModelId
    {
        return $this->default;
    }

    public function find(ModelId $id): ?ModelDefinition
    {
        return $this->models[$id->value()] ?? null;
    }

    public function resolve(string $id): ModelDefinition
    {
        $definition = $this->models[trim($id)] ?? null;

        return $definition ?? $this->defaultDefinition();
    }

    /** @return list<ModelDefinition> */
    public function all(): array
    {
        return array_values($this->models);
    }

    /** @return list<ModelDefinition> */
    public function escalationChain(ModelId $id, int $limit): array
    {
        $keys = array_keys($this->models);
        $start = array_search($this->keyFor($id), $keys, true);
        if ($start === false) {
            return [];
        }
        $slice = array_slice($keys, $start, max(1, $limit + 1));

        return array_map(fn(string $key): ModelDefinition => $this->models[$key], $slice);
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_keys($this->models);
    }

    private function defaultDefinition(): ModelDefinition
    {
        return $this->models[$this->default->value()];
    }

    private function keyFor(ModelId $id): string
    {
        return isset($this->models[$id->value()]) ? $id->value() : $this->default->value();
    }
}
