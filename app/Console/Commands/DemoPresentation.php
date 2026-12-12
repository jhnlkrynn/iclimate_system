<?php

namespace App\Console\Commands;

use Database\Seeders\PresentationDemoSeeder;
use Illuminate\Console\Command;

class DemoPresentation extends Command
{
    protected $signature = 'demo:presentation
        {--remove : Delete exactly the rows the last run created (from storage/app/demo/presentation-ids.json)}
        {--production : Allow running while APP_ENV=production (back up the database first)}';

    protected $description = 'Add presentation demo activity (farms, plantings, MAO work, feed) for the @iclimate.test farmer accounts.';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('production')) {
            $this->error('APP_ENV=production: back up the database, then pass --production.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            $counts = PresentationDemoSeeder::remove();
            $this->table(['Table', 'Rows deleted'], collect($counts)->map(fn ($n, $t) => [$t, $n])->values()->all());

            return self::SUCCESS;
        }

        $counts = (new PresentationDemoSeeder)->run();
        $this->table(['Table', 'Rows created'], collect($counts)->map(fn ($n, $t) => [$t, $n])->values()->all());
        $this->line('Next: php artisan iclimate:warm-farmer-yields, then php artisan cache:clear so dashboards pick up the new rows.');

        return self::SUCCESS;
    }
}
