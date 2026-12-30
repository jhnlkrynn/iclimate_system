<?php

namespace Tests\Unit;

use App\Support\PlainAdvisoryWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Real PAGASA sentences from the live site: simpler words, never a weaker or stronger warning. */
class PlainAdvisoryWordsTest extends TestCase
{
    public static function bulletins(): array
    {
        return [
            ['Partly cloudy to cloudy skies with isolated rainshowers', 'It may rain in some places.', 'Maaaring umulan sa ilang lugar.'],
            ['Partly cloudy to cloudy skies with isolated light rains.', 'It may rain lightly in some places.', 'Maaaring umulan nang mahina sa ilang lugar.'],
            ['Partly cloudy to cloudy skies with isolated rainshowers Partly cloudy to cloudy skies with isolated rainshowers or thunderstorms', 'It may rain or thunder in some places.', 'Maaaring umulan o kumulog sa ilang lugar.'],
            ['Cloudy skies with scattered rains and thunderstorms.', 'It will rain and thunder in many places.', 'Uulan at kukulog sa maraming lugar.'],
            ['Cloudy skies with scattered rains and isolated thunderstorms', 'It will rain in many places and may thunder in some places.', 'Uulan sa maraming lugar at maaaring kumulog sa ilang lugar.'],
            ['The rest of the country will have generally fair weather conditions apart from isolated rainshowers or thunderstorms due to the easterlies.', 'Good weather, but it may rain or thunder in some places.', 'Maganda ang panahon, pero maaaring umulan o kumulog sa ilang lugar.'],
            ['Light to moderate rains expected in Lian and Batangas.', 'Expect light to medium rain in Lian.', 'Asahan ang mahina hanggang katamtamang ulan sa Lian.'],
            ['3 #NCR_PRSD Issued at: 12:15 PM, 18 December 2026(Friday) Moderate to heavy rainshowers with lightning and strong winds are expected over Batangas (Calatagan, Lian, Balayan), Bulacan (Angat) within the next 2 hours.', 'Expect heavy rain, lightning and strong wind in Lian.', 'Asahan ang malakas na ulan, kidlat at malakas na hangin sa Lian.'],
            ['Heavy rain over Lipa City, Batangas.', 'Expect heavy rain in parts of Batangas.', 'Asahan ang malakas na ulan sa ilang bahagi ng Batangas.'],
            ['Light to moderate with occasional heavy rains are expected over Batangas(San Jose, Lipa).', 'Expect rain in parts of Batangas that is heavy at times.', 'Asahan ang ulan na lumalakas paminsan-minsan sa ilang bahagi ng Batangas.'],
        ];
    }

    #[DataProvider('bulletins')]
    public function test_pagasa_forecasts_in_everyday_words(string $text, string $en, string $fil): void
    {
        $this->assertSame($en, PlainAdvisoryWords::pagasa($text, 'en'));
        $this->assertSame($fil, PlainAdvisoryWords::pagasa($text, 'fil'));
    }

    public function test_the_ten_day_outlook_keeps_pagasas_numbers_for_batangas(): void
    {
        $text = 'Region 4A CALABARZON WEATHER CONDITIONS Forecast Rainfall (mm): 0 – 90 Relative Humidity (%): 50 – 90 No. of Rainy Days (>1 mm): Quezon: 2 – 6; Rest: 1 – 4 Temperature (°C): Upland: 19 – 31';
        $this->assertSame('It may rain on 1 to 4 days. Total rain: 0 to 90 mm.', PlainAdvisoryWords::outlook($text, 'en'));
        $this->assertSame('Maaaring umulan nang 1 hanggang 4 araw. Kabuuang ulan: 0 hanggang 90 mm.', PlainAdvisoryWords::outlook($text, 'fil'));
        $this->assertSame('It may rain on 3 to 6 days. Total rain: 0 to 50 mm.', PlainAdvisoryWords::outlook('Forecast Rainfall (mm): Quezon: 10 – 100; Rest: 0 – 50 Relative Humidity (%): 50 – 98 No. of Rainy Days (>1 mm): Quezon: 4 – 8; Rest: 3 – 6 Temperature (°C): x', 'en'));
        $this->assertNull(PlainAdvisoryWords::outlook('Partly cloudy skies.', 'en'));
    }

    public function test_flood_danger_is_never_dropped(): void
    {
        $this->assertSame('Expect heavy rain in Lian, with possible floods and landslides.', PlainAdvisoryWords::pagasa('Heavy rains are expected over Batangas (Lian). Hazards include flash floods and landslides.', 'en'));
        $this->assertNull(PlainAdvisoryWords::pagasa('Flooding is expected in Batangas.', 'en'));
    }

    public function test_typhoons_warning_levels_and_other_places_keep_the_exact_words(): void
    {
        foreach ([
            'Tropical Cyclone Wind Signal No. 2 is raised over Batangas with heavy rains.',
            'ORANGE WARNING LEVEL: Batangas. Heavy rains are expected.',
            'The amihan will continue to bring rains over Cagayan Valley and Apayao.',
            'Municipal office notice.',
        ] as $text) {
            $this->assertNull(PlainAdvisoryWords::pagasa($text, 'en'), $text);
        }
    }

    public function test_iclimates_own_sentences_and_titles(): void
    {
        $this->assertSame('Rain is expected, so you may wait before watering your field.', PlainAdvisoryWords::sentence('Significant rainfall is expected, so irrigation may be delayed when field conditions allow.', 'en'));
        $this->assertNull(PlainAdvisoryWords::sentence('Ihanda ang palayan sa malakas na ulan.', 'fil'));
        $this->assertSame('You May Wait Before Watering (Next 24 Hours)', PlainAdvisoryWords::title('24-Hour Consider Postponing Irrigation'));
        $this->assertSame('Isang payo ng MAO', PlainAdvisoryWords::title('Isang payo ng MAO'));
    }
}
