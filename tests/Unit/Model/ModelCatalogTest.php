<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Domain\Exception\ValidationException;
use App\Domain\Model\ModelId;
use App\Infrastructure\Model\YamlModelCatalog;
use PHPUnit\Framework\TestCase;

final class ModelCatalogTest extends TestCase
{
    public function testLoadsTheRepositoryCatalog(): void
    {
        $catalog = (new YamlModelCatalog(dirname(__DIR__, 3) . '/config/models.yaml'))->load();

        self::assertSame('ens26.1-flash', $catalog->defaultId()->value());
        self::assertCount(5, $catalog->all());
        self::assertSame(
            ['ens26.1-lite', 'ens26.1-flash', 'ens26.1-plus', 'ens26.1-pro', 'ens26.1-max'],
            $catalog->ids(),
        );

        $flash = $catalog->resolve('ens26.1-flash');
        self::assertSame('Ensemble 26.1 Flash', $flash->name());
        self::assertSame(10_000, $flash->price()->cachedInputMicros());
        self::assertSame(310_000, $flash->price()->inputMicros());
        self::assertSame(1_200_000, $flash->price()->outputMicros());
        self::assertSame('deepseek/deepseek-flash#low', $flash->internal()->model());
        self::assertSame('siliconflow/zai-org/GLM-5.3-Flash#low', $flash->internal()->fallback());
        self::assertSame('free-tier/deepseek-flash#none', $flash->internal()->subagent());
        self::assertSame('deepseek/deepseek-flash#none', $flash->internal()->fallbackSubagent());
        self::assertSame(0.30, $flash->internal()->budgetFactor());
        self::assertSame('balanced', $flash->internal()->economy());
        self::assertSame(128_000, $flash->internal()->contextWindow());
        self::assertSame(32_000, $flash->internal()->maxOutputTokens());
        self::assertSame(300_000, $flash->internal()->runBudgetMicros());
        self::assertSame(64, $flash->limits()->requestsPerMinute());
        self::assertSame(4_000_000, $flash->limits()->tokensPerMinute());

        self::assertSame(64_000, $catalog->resolve('ens26.1-lite')->internal()->contextWindow());
        self::assertSame(400_000, $catalog->resolve('ens26.1-lite')->internal()->runBudgetMicros());
        self::assertSame(256_000, $catalog->resolve('ens26.1-plus')->internal()->contextWindow());
        self::assertSame(512_000, $catalog->resolve('ens26.1-pro')->internal()->contextWindow());

        $max = $catalog->resolve('ens26.1-max');
        self::assertSame('generous', $max->internal()->economy());
        self::assertSame(1_000_000, $max->internal()->contextWindow());
        self::assertSame(64_000, $max->internal()->maxOutputTokens());
        self::assertSame(600_000, $max->internal()->runBudgetMicros());
        self::assertSame(512, $max->limits()->requestsPerMinute());
        self::assertSame(512_000_000, $max->limits()->tokensPerMinute());
    }

    public function testBuildsTheEscalationChainInCatalogOrder(): void
    {
        $catalog = (new YamlModelCatalog(dirname(__DIR__, 3) . '/config/models.yaml'))->load();

        $chain = $catalog->escalationChain(new ModelId('ens26.1-lite'), 2);
        self::assertSame(
            ['ens26.1-lite', 'ens26.1-flash', 'ens26.1-plus'],
            array_map(static fn($model): string => $model->id()->value(), $chain),
        );
        $top = $catalog->escalationChain(new ModelId('ens26.1-max'), 2);
        self::assertSame(['ens26.1-max'], array_map(static fn($model): string => $model->id()->value(), $top));
    }

    public function testUnknownModelsFallBackToTheDefault(): void
    {
        $catalog = (new YamlModelCatalog(dirname(__DIR__, 3) . '/config/models.yaml'))->load();

        self::assertSame($catalog->resolve('ens26.1-flash'), $catalog->resolve('legacy/unknown'));
        self::assertSame($catalog->resolve('ens26.1-flash'), $catalog->resolve(''));
    }

    public function testCostMicrosChargesReasoningAsOutput(): void
    {
        $price = (new YamlModelCatalog(dirname(__DIR__, 3) . '/config/models.yaml'))
            ->load()
            ->resolve('ens26.1-flash')
            ->price();

        self::assertSame(310_000, $price->costMicros(1_000_000, 0, 0));
        self::assertSame(1_200_000, $price->costMicros(0, 1_000_000, 0));
        self::assertSame(1_200_000, $price->costMicros(0, 0, 0, 1_000_000));
        self::assertSame(10_000, $price->costMicros(0, 0, 1_000_000));
    }

    public function testRejectsAnInvalidCatalog(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'models');
        self::assertIsString($path);
        file_put_contents($path, "default: missing\nmodels:\n  ens26.1-lite:\n    name: Lite\n    price_per_million:\n      cached_input_tokens: 0.01\n      input_tokens: 0.15\n      output_tokens: 0.5\n    internal:\n      model: siliconflow/Qwen\n      run_budget_micros: 200000\n");

        try {
            $this->expectException(ValidationException::class);
            (new YamlModelCatalog($path))->load();
        } finally {
            unlink($path);
        }
    }

    public function testRejectsANegativeTokenCount(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'models');
        self::assertIsString($path);
        file_put_contents($path, "default: a\nmodels:\n  a:\n    name: A\n    price_per_million:\n      cached_input_tokens: 0.01\n      input_tokens: 0.1\n      output_tokens: 0.2\n    limits:\n      requests_per_minute: 1\n      tokens_per_minute: 100\n    internal:\n      model: deepseek/deepseek-flash\n      run_budget_micros: 200000\n      max_output_tokens: -1\n");

        try {
            $this->expectException(ValidationException::class);
            (new YamlModelCatalog($path))->load();
        } finally {
            unlink($path);
        }
    }

    public function testRejectsAMissingRunBudget(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'models');
        self::assertIsString($path);
        file_put_contents($path, "default: a\nmodels:\n  a:\n    name: A\n    price_per_million:\n      cached_input_tokens: 0.01\n      input_tokens: 0.1\n      output_tokens: 0.2\n    limits:\n      requests_per_minute: 1\n      tokens_per_minute: 100\n    internal:\n      model: deepseek/deepseek-flash\n");

        try {
            $this->expectException(ValidationException::class);
            (new YamlModelCatalog($path))->load();
        } finally {
            unlink($path);
        }
    }

    public function testRejectsABudgetFactorOutsideTheRange(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'models');
        self::assertIsString($path);
        file_put_contents($path, "default: a\nmodels:\n  a:\n    name: A\n    price_per_million:\n      cached_input_tokens: 0.01\n      input_tokens: 0.1\n      output_tokens: 0.2\n    internal:\n      model: deepseek/deepseek-flash\n      run_budget_micros: 200000\n      budget_factor: 0\n");

        try {
            $this->expectException(ValidationException::class);
            (new YamlModelCatalog($path))->load();
        } finally {
            unlink($path);
        }
    }
}
