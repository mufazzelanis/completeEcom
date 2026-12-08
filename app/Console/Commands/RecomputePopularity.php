<?php

namespace App\Console\Commands;

use App\Support\Popularity;
use Illuminate\Console\Command;

class RecomputePopularity extends Command
{
    protected $signature = 'products:popularity';

    protected $description = 'Recompute each product\'s trending score (shop default order + Trending badge)';

    public function handle(): int
    {
        $n = Popularity::recompute();
        $this->info("Trending scores updated ({$n} changed).");

        return self::SUCCESS;
    }
}
