<?php

namespace Tests\Feature;

use App\Jobs\RefreshLianBarangayWeather;
use App\Models\User;
use App\Services\Weather\FarmerDashboardWeatherService;
use App\Services\Weather\LianBarangayWeatherService;
use Database\Seeders\AiVocabularySeeder;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesBarangayWeather;
use Tests\TestCase;

/**
 * The 19-barangay weather refresh never runs inside a web request, not even after the response: on `artisan serve`
 * and on Apache with php-cgi an after-response callback still holds the request open. Pages and Climora answer from
 * the cached readings; a due refresh is a queued job (App\Jobs\RefreshLianBarangayWeather), also queued by the scheduler.
 */
class WeatherRefreshIsQueuedTest extends TestCase
{
    use FakesBarangayWeather;
    use RefreshDatabase;

    /** Requests that reached the weather provider. */
    private int $providerCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-05 16:20', 'Asia/Manila'));
        Cache::flush(); // no stored reading at all: every barangay is due
        Http::fake([
            'api.open-meteo.com/*' => function ($request) {
                $this->providerCalls++;

                return $this->openMeteoAnswer($request, fn (float $lat, float $lon) => $this->payloadFor($lat, $lon));
            },
            '*' => Http::response([], 503),
        ]);
    }

    public function test_pages_and_api_endpoints_never_call_the_weather_provider_even_when_every_reading_is_due(): void
    {
        Bus::fake([RefreshLianBarangayWeather::class]);
        $this->assertTrue(app(LianBarangayWeatherService::class)->isDue());

        $mao = User::factory()->create(['role' => User::ROLE_MAO, 'barangay' => 'Prenza']);
        $farmer = User::factory()->create(['role' => User::ROLE_FARMER, 'barangay' => 'Prenza']);

        // A test request runs the whole lifecycle, including the kernel's terminate() (after-response callbacks).
        foreach (['/', '/login/weather', '/api/weather/lian-barangays', '/api/lian/risk-map', '/api/lian/risk-forecast'] as $uri) {
            $this->assertLessThan(500, $this->get($uri)->getStatusCode(), $uri);
        }
        foreach (['/mao/dashboard', '/heat-map', '/weather-predictions', '/management/advisories', '/mao/dashboard/weather'] as $uri) {
            $this->assertLessThan(500, $this->actingAs($mao)->get($uri)->getStatusCode(), $uri);
        }
        foreach (['/farmer/dashboard', '/heat-map', '/planting-advisories', '/farmer/dashboard/weather'] as $uri) {
            $this->assertLessThan(500, $this->actingAs($farmer)->get($uri)->getStatusCode(), $uri);
        }

        $this->assertSame(0, $this->providerCalls, 'a web request called the weather provider');
        $this->assertSame('unavailable', app(LianBarangayWeatherService::class)->getCurrentWeather('Prenza')['status'], 'no page may have stored a reading');
    }

    public function test_a_due_refresh_is_queued_once_and_never_run_in_the_request(): void
    {
        Bus::fake([RefreshLianBarangayWeather::class]);
        $service = app(LianBarangayWeatherService::class);

        $this->assertTrue($service->refreshIfDue('Prenza'));
        $this->assertFalse($service->refreshIfDue('Prenza'), 'a second ask in the same request queues nothing');
        $this->assertFalse(app(LianBarangayWeatherService::class)->refreshIfDue(), 'another request within a minute queues nothing');
        $this->app->terminate();

        Bus::assertDispatchedTimes(RefreshLianBarangayWeather::class, 1);
        Bus::assertDispatched(RefreshLianBarangayWeather::class, fn (RefreshLianBarangayWeather $job) => $job->priorityBarangay === 'Prenza');
        $this->assertSame(0, $this->providerCalls);
        $this->assertSame('unavailable', $service->getCurrentWeather('Prenza')['status']);
    }

    public function test_climora_answers_from_the_cache_and_queues_the_refresh_instead_of_fetching(): void
    {
        Bus::fake([RefreshLianBarangayWeather::class]);
        $this->seed(AiVocabularySeeder::class);
        $this->mock(FarmerDashboardWeatherService::class, fn ($mock) => $mock->shouldReceive('current')->andReturn(['success' => false]));
        $farmer = User::factory()->create(['role' => User::ROLE_FARMER, 'barangay' => 'Binubusan']);

        $chat = $this->actingAs($farmer)
            ->postJson(route('ai-chat.message'), ['question' => 'What is the weather in Binubusan now?', 'save_conversation' => false])
            ->assertOk()
            ->json('chat');

        $this->assertSame(0, $this->providerCalls, 'Climora fetched the weather while the farmer waited');
        Bus::assertDispatched(RefreshLianBarangayWeather::class);
        $this->assertStringContainsString('temporarily unavailable', $chat['answer']);
    }

    public function test_the_scheduler_queues_the_refresh_job_every_ten_minutes(): void
    {
        Bus::fake([RefreshLianBarangayWeather::class]);

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => $event->description === 'iclimate:refresh-barangay-weather');

        $this->assertInstanceOf(CallbackEvent::class, $event, 'the refresh must be a queued job, not a command run by the scheduler');
        $this->assertSame('1,11,21,31,41,51 * * * *', $event->expression);

        $event->run($this->app);

        Bus::assertDispatched(RefreshLianBarangayWeather::class);
        $this->assertSame(0, $this->providerCalls, 'the scheduler itself must not fetch');
    }

    public function test_the_queued_job_refreshes_all_nineteen_barangays(): void
    {
        (new RefreshLianBarangayWeather('Prenza'))->handle();

        $this->assertGreaterThan(0, $this->providerCalls);
        $snapshot = app(LianBarangayWeatherService::class)->snapshot();
        $this->assertCount(19, $snapshot);
        $this->assertSame('fresh', $snapshot['Prenza']['status']);
        $this->assertFalse(app(LianBarangayWeatherService::class)->isDue());
    }

    private function payloadFor(float $latitude, float $longitude): array
    {
        $start = now('Asia/Manila')->startOfHour();
        $times = collect(range(0, 47))->map(fn (int $hour) => $start->copy()->addHours($hour)->format('Y-m-d\TH:i'))->all();

        return [
            'current' => [
                'time' => now('Asia/Manila')->format('Y-m-d\TH:i'),
                'temperature_2m' => 29.5, 'relative_humidity_2m' => 80, 'precipitation' => 0.0, 'rain' => 0.0,
                'weather_code' => 2, 'is_day' => 1, 'wind_speed_10m' => 10.0,
            ],
            'hourly' => [
                'time' => $times,
                'precipitation_probability' => array_fill(0, 48, 20), 'precipitation' => array_fill(0, 48, 0.0),
                'rain' => array_fill(0, 48, 0.0), 'temperature_2m' => array_fill(0, 48, 29),
                'relative_humidity_2m' => array_fill(0, 48, 80), 'wind_speed_10m' => array_fill(0, 48, 10.0),
            ],
            'daily' => [
                'time' => [now('Asia/Manila')->toDateString()],
                'precipitation_sum' => [0], 'rain_sum' => [0], 'temperature_2m_max' => [32], 'temperature_2m_min' => [24],
                'precipitation_probability_max' => [20], 'wind_speed_10m_max' => [15], 'weather_code' => [2],
                'et0_fao_evapotranspiration' => [4.5],
            ],
        ];
    }
}
