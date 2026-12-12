<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use ReflectionMethod;
use Tests\TestCase;

/** The stored weather reading names its place as text or as {name, province, ...}; both must caption the MAO Operations chart. */
class MaoOperationsWeatherSourceTest extends TestCase
{
    private function caption(?array $weather): string
    {
        $method = new ReflectionMethod(DashboardController::class, 'maoOperationsWeatherDataSource');

        return $method->invoke(app(DashboardController::class), $weather);
    }

    public function test_structured_location_is_named_not_converted_to_array_text(): void
    {
        $this->assertSame('Open-Meteo live weather for Lian, Batangas', $this->caption([
            'source' => 'Open-Meteo',
            'location' => ['name' => 'Lian', 'province' => 'Batangas', 'country' => 'Philippines', 'latitude' => 14.033],
        ]));
    }

    public function test_text_location_and_missing_reading_still_work(): void
    {
        $this->assertSame('Open-Meteo live weather for Matabungkay', $this->caption(['source' => 'Open-Meteo', 'location' => 'Matabungkay']));
        $this->assertSame('Open-Meteo live weather for Lian, Batangas', $this->caption(['source' => 'Open-Meteo']));
        $this->assertSame('Stored climate records', $this->caption(null));
    }
}
