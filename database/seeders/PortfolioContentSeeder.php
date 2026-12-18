<?php

namespace Database\Seeders;

use App\Services\PortfolioEditorial;
use Illuminate\Database\Seeder;

class PortfolioContentSeeder extends Seeder
{
    /** Creates or updates the editorial content owned by portfolio.json; see PortfolioEditorial. */
    public function run(): void
    {
        $changed = app(PortfolioEditorial::class)->sync();
        $this->command?->info($changed.' enregistrement(s) créé(s) ou mis à jour.');
    }
}
