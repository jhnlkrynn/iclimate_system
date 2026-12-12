<?php

namespace App\Services\Advisories;

use App\Models\PlantingAdvisory;
use App\Support\FarmerAdvisoryView;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 2026-12-12 (owner request): with Filipino chosen, every advisory reads in Filipino, PAGASA's official bulletins
 * included. Three sources, in this order:
 *
 *  1. Exact, fixed Filipino for the sentences iClimate writes itself (the automatic rules, the weather-watch baseline)
 *     and for PAGASA's standard forecast phrases. Done on the fly, nothing stored, no outside service.
 *  2. Otherwise a translation stored on the advisory (metadata.i18n.fil), made once in the background
 *     (TranslateAdvisoryToFilipino) by the AI service. It must keep every number of the English text, else it is not
 *     used. It is tied to a hash of the English, so an edited advisory is translated again.
 *  3. Otherwise the English, until the translation is ready. A page never waits for the AI.
 *
 * Farmers can always open PAGASA's original English words (the advisory page shows them under the translation).
 */
class AdvisoryTranslation
{
    public const FIELDS = ['title', 'summary', 'message'];

    /** Fixed English sentences iClimate or PAGASA writes, and their Filipino. Matching ignores case and spacing. */
    private const SENTENCES = [
        // AdvisoryRuleEngine::summaryFor()
        'Heavy rainfall is expected in the near-term forecast window.' => 'Inaasahan ang malakas na ulan sa mga susunod na oras o araw.',
        'Heavy rainfall appears within the checked forecast outlook.' => 'May malakas na ulan sa tinitingnang forecast.',
        'Severe rainfall conditions may increase flooding risk in agricultural areas soon.' => 'Maaaring tumaas agad ang panganib ng baha sa mga sakahan dahil sa napakalakas na ulan.',
        'Severe rainfall signals appear in the checked forecast outlook and may increase flood risk.' => 'May palatandaan ng napakalakas na ulan sa forecast na maaaring magpataas ng panganib ng baha.',
        'High temperatures may affect field work and soil moisture.' => 'Maaaring maapektuhan ng matinding init ang trabaho sa bukid at ang basa ng lupa.',
        'Strong winds may affect seedlings, farm structures, and harvested produce.' => 'Maaaring maapektuhan ng malakas na hangin ang mga punla, istruktura sa bukid, at naaning palay.',
        'Forecast conditions may support land preparation or planting activities.' => 'Maaaring angkop ang panahon para sa paghahanda ng lupa o pagtatanim.',
        'Excessive rainfall may make planting activities risky.' => 'Maaaring mapanganib ang pagtatanim dahil sa sobrang ulan.',
        'Low forecast rainfall and expected water loss may reduce field moisture.' => 'Maaaring matuyo ang bukid dahil kaunti ang inaasahang ulan at mabilis mawala ang tubig.',
        'Significant rainfall is expected, so irrigation may be delayed when field conditions allow.' => 'Inaasahan ang malakas-lakas na ulan, kaya maaaring ipagpaliban muna ang patubig kung kaya ng bukid.',
        'This advisory is generated from live Lian, Batangas forecast data and iClimate decision-support rules.' => 'Ginawa ang payong ito mula sa kasalukuyang forecast para sa Lian, Batangas at sa mga panuntunan ng iClimate.',
        // AdvisoryRuleEngine::baselineMessage()
        'No high-risk advisory rule was triggered for Lian, Batangas.' => 'Walang nakitang mapanganib na kondisyon para sa Lian, Batangas.',
        'Continue monitoring because local field conditions can change.' => 'Patuloy na bantayan dahil maaaring magbago ang kondisyon sa bukid.',
        // PAGASA's standard forecast phrases (their own Filipino wording where PAGASA publishes one).
        'Partly cloudy to cloudy skies with isolated rainshowers or thunderstorms.' => 'Bahagyang maulap hanggang maulap na kalangitan na may pulu-pulong pag-ulan o pagkidlat-pagkulog.',
        'Partly cloudy to cloudy skies with isolated rainshowers.' => 'Bahagyang maulap hanggang maulap na kalangitan na may pulu-pulong pag-ulan.',
        'Partly cloudy to cloudy skies with isolated light rains.' => 'Bahagyang maulap hanggang maulap na kalangitan na may pulu-pulong mahinang pag-ulan.',
        'Cloudy skies with scattered rainshowers and thunderstorms.' => 'Maulap na kalangitan na may kalat-kalat na pag-ulan at pagkidlat-pagkulog.',
        'Cloudy skies with scattered rains and thunderstorms.' => 'Maulap na kalangitan na may kalat-kalat na pag-ulan at pagkidlat-pagkulog.',
        'Mostly cloudy skies with isolated rainshowers or thunderstorms.' => 'Halos maulap na kalangitan na may pulu-pulong pag-ulan o pagkidlat-pagkulog.',
        'Cloudy skies with rains.' => 'Maulap na kalangitan na may mga pag-ulan.',
        'Fair weather.' => 'Maaliwalas na panahon.',
        'The rest of the country will experience partly cloudy to cloudy skies with isolated rainshowers or thunderstorms.' => 'Sa natitirang bahagi ng bansa, bahagyang maulap hanggang maulap na kalangitan na may pulu-pulong pag-ulan o pagkidlat-pagkulog.',
        'The rest of the country will be partly cloudy to cloudy with isolated rainshowers or thunderstorms.' => 'Sa natitirang bahagi ng bansa, bahagyang maulap hanggang maulap na may pulu-pulong pag-ulan o pagkidlat-pagkulog.',
    ];

    /** AdvisoryRuleEngine::horizonDefinitions() descriptions. */
    private const HORIZONS = [
        'refreshed every hour using the latest available forecast data for Lian, Batangas' => 'ina-update bawat oras gamit ang pinakabagong forecast para sa Lian, Batangas',
        'next 24-hour farm advisory window for Lian, Batangas' => 'payo sa bukid para sa susunod na 24 oras sa Lian, Batangas',
        'seven-day farm advisory outlook for Lian, Batangas' => 'pananaw sa bukid para sa susunod na 7 araw sa Lian, Batangas',
        'extended outlook based on the longest available Open-Meteo forecast window for Lian, Batangas' => 'mas mahabang pananaw batay sa pinakamahabang forecast ng Open-Meteo para sa Lian, Batangas',
        'forecast data' => 'datos ng forecast',
    ];

    /** The usual titles of PAGASA bulletins and MAO advisories (numbers and place names kept). */
    private const TITLES = [
        '/^Batangas Provincial Weather Forecast$/i' => 'Forecast ng Panahon sa Lalawigan ng Batangas',
        '/^PAGASA Weekly Weather Outlook$/i' => 'Lingguhang Pananaw sa Panahon ng PAGASA',
        '/^(?:PAGASA )?Daily Weather Forecast$/i' => 'Pang-araw-araw na Forecast ng Panahon',
        '/^Heavy Rainfall Warning(\s+No\.?\s*\d+)?$/i' => 'Babala sa Malakas na Ulan$1',
        '/^Thunderstorm Advisory(\s+No\.?\s*\d+)?$/i' => 'Abiso sa Pagkidlat-Pagkulog$1',
        '/^General Flood Advisory(\s+No\.?\s*\d+)?$/i' => 'Pangkalahatang Abiso sa Baha$1',
        '/^Tropical Cyclone Bulletin(\s+No\.?\s*\d+)?$/i' => 'Bulletin sa Bagyo$1',
        '/^Planting Advisory\s*([–-])\s*(.+)$/u' => 'Payo sa Pagtatanim $1 $2',
    ];

    private const SPANS = ['Hourly Update' => 'Oras-oras na Update', '24-Hour' => '24 Oras', '7-Day' => '7 Araw', '16-Day' => '16 Araw', 'Forecast' => 'Forecast'];

    // ------------------------------------------------------------------ reading

    /** The field (title, summary or message) in the reader's language. */
    public static function text(PlantingAdvisory $advisory, string $field, ?string $locale = null): string
    {
        $english = self::english($advisory, $field);
        if (($locale ?? app()->getLocale()) !== 'fil' || trim($english) === '') {
            return $english;
        }

        return self::fixed($advisory, $field, $english) ?? self::stored($advisory, $field) ?? $english;
    }

    /** True when the Filipino shown is a translation of PAGASA's (or another outside) English, not iClimate's own text. */
    public static function isTranslatedFromEnglish(PlantingAdvisory $advisory): bool
    {
        $method = data_get($advisory->metadata, 'i18n.fil.method');

        return $method === 'ai' && self::stored($advisory, 'summary') !== null;
    }

    public static function english(PlantingAdvisory $advisory, string $field): string
    {
        return match ($field) {
            'title' => (string) $advisory->title,
            'summary' => $advisory->displaySummary(),
            default => $advisory->displayMessage(),
        };
    }

    /** Exact Filipino when every sentence of the text is one iClimate or PAGASA always writes the same way. */
    public static function fixed(PlantingAdvisory $advisory, string $field, ?string $english = null): ?string
    {
        $english ??= self::english($advisory, $field);
        if ($field === 'title') {
            $fil = FarmerAdvisoryView::localizeTitle($english, 'fil');
            if ($fil !== $english) {
                return $fil;
            }
            foreach (self::TITLES as $pattern => $replacement) {
                if (preg_match($pattern, trim($english))) {
                    return (string) preg_replace($pattern, $replacement, trim($english));
                }
            }

            return null;
        }

        return self::sentencesToFilipino($english);
    }

    /** The stored AI translation, only while it still belongs to the current English. */
    public static function stored(PlantingAdvisory $advisory, string $field): ?string
    {
        $fil = data_get($advisory->metadata, 'i18n.fil');
        if (! is_array($fil) || ($fil['hash'] ?? null) !== self::hash($advisory)) {
            return null;
        }
        $text = trim((string) ($fil[$field] ?? ''));

        return $text !== '' ? $text : null;
    }

    public static function hash(PlantingAdvisory $advisory): string
    {
        return sha1(implode("\n", array_map(fn (string $f) => self::english($advisory, $f), self::FIELDS)));
    }

    /** Does this advisory still need a stored translation? (Fixed text and Filipino text do not.) */
    public static function needsTranslation(PlantingAdvisory $advisory): bool
    {
        foreach (self::FIELDS as $field) {
            $english = trim(self::english($advisory, $field));
            if ($english === '' || self::fixed($advisory, $field, $english) !== null || self::looksFilipino($english)) {
                continue;
            }
            if (self::stored($advisory, $field) === null) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ fixed sentences

    private static function sentencesToFilipino(string $text): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return null;
        }
        $prefix = '';
        // "24-Hour outlook: ..." (iClimate rules) keeps its time span.
        if (preg_match('/^(Hourly Update|24-Hour|7-Day|16-Day|Forecast) outlook:\s*/i', $text, $m)) {
            $prefix = 'Pananaw ('.(self::SPANS[$m[1]] ?? $m[1]).'): ';
            $text = substr($text, strlen($m[0]));
        }

        $parts = preg_split('/(?<=[.!?])\s+(?=[A-Z])/u', $text) ?: [$text];
        $out = [];
        foreach ($parts as $sentence) {
            $fil = self::sentence(trim($sentence));
            if ($fil === null) {
                return null;   // one unknown sentence: the whole text goes to the stored translation instead
            }
            if ($fil !== '') {
                $out[] = $fil;
            }
        }

        return $prefix.implode(' ', $out);
    }

    private static function sentence(string $s): ?string
    {
        if ($s === '') {
            return '';
        }
        $key = mb_strtolower(rtrim($s, '.').'.');
        foreach (self::SENTENCES as $en => $fil) {
            if (mb_strtolower($en) === $key) {
                return $fil;
            }
        }
        if (preg_match('/^Forecast period:\s*(\S+)\s+to\s+(\S+?)\.?$/i', $s, $m)) {
            return "Saklaw ng forecast: {$m[1]} hanggang {$m[2]}.";
        }
        if (preg_match('/^Horizon:\s*(.+?)\.?$/i', $s, $m)) {
            $h = self::HORIZONS[$m[1]] ?? null;

            return $h === null ? null : 'Saklaw: '.$h.'.';
        }
        if (preg_match('/^Highest rain probability is about ([\d.]+)%, estimated rainfall in the checked window totals about ([\d.,]+) mm, and average maximum temperature is about ([\d.]+) °C\.?$/u', $s, $m)) {
            return "Pinakamataas na tsansa ng ulan: mga {$m[1]}%. Tinatayang kabuuang ulan: mga {$m[2]} mm. Karaniwang pinakamataas na temperatura: mga {$m[3]} °C.";
        }

        return null;
    }

    // ------------------------------------------------------------------ AI translation (background only)

    /** Language guess: more common Tagalog words than English ones. Short MAO alerts are often already Filipino. */
    public static function looksFilipino(string $text): bool
    {
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tl = count(array_intersect($words, ['ang', 'ng', 'mga', 'sa', 'na', 'ay', 'at', 'kung', 'para', 'hindi', 'po', 'ninyo', 'inyong', 'ito', 'may', 'nang', 'lang', 'din', 'rin', 'ka', 'kayo']));
        $en = count(array_intersect($words, ['the', 'and', 'is', 'are', 'to', 'of', 'with', 'will', 'for', 'in', 'be', 'on', 'or', 'your', 'expected', 'skies', 'weather']));

        return $tl > 0 && $tl >= $en;
    }

    /**
     * Translates and stores the advisory's Filipino. Returns true when a usable translation was stored (or none is
     * needed). Never called while a page waits: TranslateAdvisoryToFilipino and iclimate:translate-advisories only.
     */
    public function translateAndStore(PlantingAdvisory $advisory): bool
    {
        if (! self::needsTranslation($advisory)) {
            return true;
        }
        if (! config('services.groq.enabled') || ! filled(config('services.groq.key'))) {
            return false;
        }

        $english = [];
        foreach (self::FIELDS as $field) {
            $english[$field] = trim(self::english($advisory, $field));
        }
        // An identical bulletin text (PAGASA repeats its daily wording) is translated once.
        $cacheKey = 'advisory-fil:v1:'.sha1(json_encode($english));
        $fil = Cache::get($cacheKey);
        if (! is_array($fil)) {
            $fil = $this->callAi($english);
            if ($fil === null) {
                return false;
            }
            Cache::put($cacheKey, $fil, now()->addDays(30));
        }

        foreach (self::FIELDS as $field) {
            // A field iClimate already has exact Filipino for, or that is already Filipino, keeps that.
            if ($english[$field] === '' || self::looksFilipino($english[$field])) {
                $fil[$field] = $english[$field];
            }
            if (! self::keepsNumbers($english[$field], (string) ($fil[$field] ?? ''))) {
                Log::warning('Advisory translation dropped: numbers changed.', ['advisory' => $advisory->id, 'field' => $field]);

                return false;
            }
        }

        $metadata = $advisory->metadata ?? [];
        $metadata['i18n']['fil'] = [
            'title' => $fil['title'] ?? '', 'summary' => $fil['summary'] ?? '', 'message' => $fil['message'] ?? '',
            'hash' => self::hash($advisory), 'method' => 'ai', 'translated_at' => now()->toIso8601String(),
        ];
        $advisory->forceFill(['metadata' => $metadata])->saveQuietly();

        return true;
    }

    /** Every number in the English (amounts, dates, signal numbers, times) must appear in the Filipino. */
    public static function keepsNumbers(string $english, string $filipino): bool
    {
        if (trim($english) !== '' && trim($filipino) === '') {
            return false;
        }
        preg_match_all('/\d+(?:[.,:]\d+)*/', $english, $en);
        preg_match_all('/\d+(?:[.,:]\d+)*/', $filipino, $tl);
        $have = array_count_values($tl[0]);
        foreach (array_count_values($en[0]) as $number => $count) {
            if (($have[$number] ?? 0) < $count) {
                return false;
            }
        }

        return true;
    }

    /** @param  array{title: string, summary: string, message: string}  $english */
    private function callAi(array $english): ?array
    {
        $system = 'You translate Philippine agricultural weather advisories from English into Filipino (Tagalog) for rice farmers in Lian, Batangas. '
            .'Translate faithfully: do not add, remove, soften or strengthen any information. '
            .'Keep every number, unit, date, time, percentage, signal number, place name, agency name (PAGASA, MAO, NDRRMC) and bulletin number exactly as written. '
            .'Use simple everyday Filipino and PAGASA\'s usual Filipino weather terms (for example "pulu-pulong pag-ulan", "pagkidlat-pagkulog", "bahagyang maulap"). '
            .'If a field is empty, return it empty. Reply only with JSON: {"title": "...", "summary": "...", "message": "..."}.';

        try {
            $response = Http::withToken((string) config('services.groq.key'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(60)
                ->post(rtrim((string) config('services.groq.base_url', 'https://api.groq.com/openai/v1'), '/').'/chat/completions', [
                    'model' => (string) config('services.groq.model', 'openai/gpt-oss-120b'),
                    'temperature' => 0,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => json_encode($english, JSON_UNESCAPED_UNICODE)],
                    ],
                ]);
            if (! $response->successful()) {
                Log::warning('Advisory translation failed.', ['status' => $response->status()]);

                return null;
            }
            $json = json_decode((string) data_get($response->json(), 'choices.0.message.content'), true);

            return is_array($json) && isset($json['title'], $json['summary'], $json['message'])
                ? ['title' => (string) $json['title'], 'summary' => (string) $json['summary'], 'message' => (string) $json['message']]
                : null;
        } catch (Throwable $e) {
            Log::warning('Advisory translation failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return null;
        }
    }
}
