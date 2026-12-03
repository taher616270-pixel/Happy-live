<?php

namespace Modules\Wallet\Support\ProfitSources;

/**
 * Who has profit rows to log. Features register their source from their own provider; with none registered
 * there is nothing to log and the command does nothing. One instance per container (AppServiceProvider).
 */
final class ProfitSources
{
    /** @var array<string, ProfitSource> keyed by table, so a provider that boots twice registers once */
    private array $sources = [];

    public function register(ProfitSource $source): void
    {
        $this->sources[$source->connection() . '.' . $source->table()] = $source;
    }

    /** @return list<ProfitSource> in registration order */
    public function all(): array
    {
        return array_values($this->sources);
    }
}
