<?php

namespace App\Support;

use App\Models\PlantingAdvisory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Turns an advisory into the plain-language pieces shown in the farmer's advisory popup
 * (resources/views/advisories/_modal.blade.php).
 *
 * Only wording and layout change here: every sentence comes from the advisory itself,
 * every number comes unchanged from AdvisoryWeatherService, and nothing is stored.
 * The one addition is the short "what this can mean for your field" lines, which are
 * fixed explanations picked by the kind of weather the advisory itself names.
 */
class FarmerAdvisoryView
{
    /** How an instruction starts ("Consider delaying...", "Do not spray..."), as opposed to "Rain is likely today." */
    private const ACTION_START = '/^(consider|delay|postpone|check|inspect|avoid|do not|don\'t|drain|clear|harvest|secure|prepare|keep|monitor|watch|move|store|wait|ask|follow|plan|protect|cover|stay|irrigate|continue|schedule|use|apply|make sure|ensure|reinforce|repair|plant|dry|bring|tie|stop|start|finish|listen|be ready)\b/i';

    /** Short explanations per kind of weather, worded with "may/can" so they never overstate the advisory. */
    private const FARM_EFFECTS = [
        'typhoon' => [
            'Strong wind and heavy rain can damage rice plants and farm structures.',
            'Low-lying fields may flood.',
        ],
        'heavy_rain' => [
            'Low-lying fields may flood or hold too much water.',
            'Heavy rain can wash away fertilizer or spray.',
        ],
        'thunderstorm' => [
            'Sudden strong rain and lightning are possible.',
            'Working in an open field during a thunderstorm is not safe.',
        ],
        'rain' => [
            'Your field may get extra water from the rain.',
            'Rain can wash away fertilizer or spray put on just before it falls.',
        ],
        'heat' => [
            'Hot weather dries the soil and field water faster.',
            'Heat can stress rice plants and people working in the field.',
        ],
        'dry' => [
            'Your field may get less rain than usual, so water may run low.',
            'Young rice plants need enough water to grow well.',
        ],
        'wind' => [
            'Strong wind can bend or knock down tall rice plants.',
        ],
    ];

    private const HAZARD_PATTERNS = [
        'typhoon' => '/typhoon|tropical (storm|depression|cyclone)|signal no/i',
        'heavy_rain' => '/heavy rain|flood|excessive rain/i',
        'thunderstorm' => '/thunderstorm/i',
        'rain' => '/\brain|shower/i',                       // \b: not "drainage"
        'heat' => '/\bheat\b|hot weather|high temperature/i',
        'dry' => '/\bdry\b|dry spell|drought|below[- ]normal rain|water shortage|low (forecast )?rainfall|water loss|supplemental irrigation/i',
        'wind' => '/strong wind|gust/i',
    ];

    /**
     * TC-LOC-001 (2026-12-07): the fixed words the advisory list writes itself (what the weather means for the field,
     * source names, the area of an official bulletin) in Filipino. The bulletin's own text is PAGASA's and stays as is.
     */
    private const FILIPINO = [
        'Strong wind and heavy rain can damage rice plants and farm structures.' => 'Maaaring masira ng malakas na hangin at ulan ang palay at mga istruktura sa bukid.',
        'Low-lying fields may flood.' => 'Maaaring bahain ang mabababang bukid.',
        'Low-lying fields may flood or hold too much water.' => 'Maaaring bahain o sumobra ang tubig sa mabababang bukid.',
        'Heavy rain can wash away fertilizer or spray.' => 'Maaaring matangay ng malakas na ulan ang pataba o ini-spray.',
        'Sudden strong rain and lightning are possible.' => 'Maaaring biglang lumakas ang ulan at kumidlat.',
        'Working in an open field during a thunderstorm is not safe.' => 'Hindi ligtas magtrabaho sa bukas na bukid habang may kulog at kidlat.',
        'Your field may get extra water from the rain.' => 'Maaaring madagdagan ng tubig ang inyong bukid dahil sa ulan.',
        'Rain can wash away fertilizer or spray put on just before it falls.' => 'Maaaring matangay ng ulan ang pataba o ini-spray bago ito umulan.',
        'Hot weather dries the soil and field water faster.' => 'Mas mabilis matuyo ang lupa at tubig sa bukid kapag mainit.',
        'Heat can stress rice plants and people working in the field.' => 'Nakapapagod sa palay at sa mga nagtatrabaho sa bukid ang matinding init.',
        'Your field may get less rain than usual, so water may run low.' => 'Maaaring mas kaunti ang ulan sa inyong bukid kaysa karaniwan, kaya maaaring kulangin ang tubig.',
        'Young rice plants need enough water to grow well.' => 'Kailangan ng batang palay ng sapat na tubig para lumaki nang maayos.',
        'Strong wind can bend or knock down tall rice plants.' => 'Maaaring baluktutin o ihiga ng malakas na hangin ang matataas na palay.',
        'MAO Alert' => 'Alerto ng MAO',
        'MAO-Reviewed Advisory' => 'Payong sinuri ng MAO',
        'Unverified source' => 'Hindi pa beripikadong pinagmulan',
        'Open-Meteo + iClimate Local Guidance' => 'iClimate, gamit ang forecast ng Open-Meteo',
        'CALABARZON (includes Lian, Batangas)' => 'CALABARZON, kasama ang Lian',
        'National outlook (includes Lian, Batangas)' => 'Buong bansa, kasama ang Lian',
        'Lian, Batangas · Province-wide advisory' => 'Buong Batangas, kasama ang Lian',
        'All Lian Barangays' => 'Lahat ng barangay ng Lian',
    ];

    /** 2026-12-30: the area and source names saved with an advisory, in simpler English (same area, same source). */
    private const PLAIN_ENGLISH = [
        'Lian, Batangas · Province-wide advisory' => 'All of Batangas, including Lian',
        'CALABARZON (includes Lian, Batangas)' => 'CALABARZON, including Lian',
        'National outlook (includes Lian, Batangas)' => 'Whole country, including Lian',
        'All Lian Barangays' => 'All barangays in Lian',
        'Open-Meteo + iClimate Local Guidance' => 'iClimate, using the Open-Meteo forecast',
    ];

    /** One of the fixed English phrases above in the reader's language; any other text as it is. */
    public static function localize(string $text, string $locale): string
    {
        return $locale === 'fil' ? (self::FILIPINO[$text] ?? $text) : (self::PLAIN_ENGLISH[$text] ?? $text);
    }

    /** TC-LOC-001: the names of the automatic advisory rules (AdvisoryRuleEngine) and their time spans, in Filipino. */
    private const RULE_TITLES = [
        'Heavy Rainfall Warning' => 'Babala sa Malakas na Ulan',
        'Severe Rainfall and Flooding Risk' => 'Panganib ng Napakalakas na Ulan at Baha',
        'High Temperature Advisory' => 'Payo sa Matinding Init',
        'Strong Wind Advisory' => 'Payo sa Malakas na Hangin',
        'Potentially Favorable Planting Conditions' => 'Maaaring Maganda ang Kondisyon sa Pagtatanim',
        'Consider Delaying Planting Activities' => 'Pag-isipang Ipagpaliban ang Pagtatanim',
        'Supplemental Irrigation May Be Needed' => 'Maaaring Kailangan ng Dagdag na Patubig',
        'Consider Postponing Irrigation' => 'Pag-isipang Ipagpaliban ang Pagpapatubig',
        'Consider Harvesting Before Expected Rainfall' => 'Pag-isipang Mag-ani Bago ang Inaasahang Ulan',
        'Delay Harvesting During Hazardous Weather' => 'Ipagpaliban ang Pag-aani Habang Mapanganib ang Panahon',
        'Lian Weather Watch' => 'Pagbabantay sa Panahon sa Lian',
    ];

    private const RULE_SPANS = ['Hourly Update' => 'Oras-oras na Update', '24-Hour' => '24 Oras', '7-Day' => '7 Araw', '16-Day' => '16 Araw'];

    /**
     * The title of an automatic advisory ("24-Hour Supplemental Irrigation May Be Needed") in the reader's language. A
     * title an MAO typed (or a PAGASA bulletin's) is returned as it is.
     */
    public static function localizeTitle(string $title, string $locale): string
    {
        if ($locale !== 'fil') {
            return $title;
        }
        foreach (['' => ''] + self::RULE_SPANS as $span => $spanFil) {
            $rest = $span === '' ? $title : (str_starts_with($title, $span.' ') ? substr($title, strlen($span) + 1) : null);
            if ($rest !== null && isset(self::RULE_TITLES[$rest])) {
                return self::RULE_TITLES[$rest].($span === '' ? '' : ' ('.$spanFil.')');
            }
        }

        return self::localize($title, $locale);
    }

    /** 2026-12-12: the reader's language; every text this view returns follows it (AdvisoryTranslation for the advisory's own words). */
    private readonly string $locale;

    public function __construct(private readonly PlantingAdvisory $advisory, ?string $locale = null)
    {
        $this->locale = ($locale ?? (app()->bound('translator') ? app()->getLocale() : 'en')) === 'fil' ? 'fil' : 'en';
    }

    private bool $rainIsNear = false;

    /** Another advisory in effect warns of rain: fair-weather steps ("Spray, fertilize...") become "Wait for dry weather...". */
    public function whileRainIsNear(bool $near = true): static
    {
        $this->rainIsNear = $near;

        return $this;
    }

    private function t(string $key, array $replace = []): string
    {
        if (! app()->bound('translator')) {   // plain unit tests: the English file as written
            $line = (string) data_get(require dirname(__DIR__, 2).'/lang/en/advisory_view.php', $key, $key);

            return strtr($line, collect($replace)->mapWithKeys(fn ($v, $k) => [':'.$k => (string) $v])->all());
        }

        return (string) trans('advisory_view.'.$key, $replace, $this->locale);
    }

    public function isPagasa(): bool
    {
        return $this->advisory->isOfficialPagasa();
    }

    /** Who the advice comes from, in words a farmer knows. */
    public function sourceName(?User $viewer = null): string
    {
        $source = (string) $this->advisory->source;


        return match (true) {
            $this->isPagasa() => $this->t('source.pagasa'),
            stripos($source, 'mao') !== false => $this->t('source.mao'),
            default => $this->t('source.iclimate'),
        };
    }

    /** Small line above the title. */
    public function eyebrow(): string
    {
        return match (true) {
            $this->isPagasa() => $this->t('eyebrow.pagasa'),
            stripos((string) $this->advisory->source, 'mao') !== false => $this->t('eyebrow.mao'),
            default => $this->t('eyebrow.iclimate'),
        };
    }

    public function area(): string
    {
        return $this->advisory->target_barangay
            ? $this->t('area.barangay', ['barangay' => $this->advisory->target_barangay])
            : $this->t('area.all');
    }

    public function farmerArea(): string
    {
        if ($scope = data_get($this->advisory->metadata, 'scope_name')) {
            return self::localize((string) $scope, $this->locale);
        }

        return $this->advisory->target_barangay
            ? $this->t('area.farmer_barangay', ['barangay' => $this->advisory->target_barangay])
            : $this->t('area.farmer_all');
    }

    public function farmerRiskLevel(): string
    {
        return match ($this->advisory->severity) {
            PlantingAdvisory::SEVERITY_CRITICAL => 'Severe',
            PlantingAdvisory::SEVERITY_HIGH => 'High',
            PlantingAdvisory::SEVERITY_MODERATE => 'Moderate',
            default => 'Low',
        };
    }

    public function farmerRiskTone(): string
    {
        return match ($this->farmerRiskLevel()) {
            'Severe', 'High' => 'danger',
            'Moderate' => 'watch',
            default => 'good',
        };
    }

    public function farmerEffect(): string
    {
        // Local barangay guidance: its summary is a list of readings (shown separately on the card); what they mean is
        // the condition named in the title ("San Diego Farm Weather Guidance: Rain Expected in the Next 24 Hours").
        $title = (string) $this->advisory->title;
        if (str_starts_with((string) $this->advisory->generation_key, 'local-current:') && str_contains($title, ': ')) {
            $condition = trim(Str::after($title, ': '));
            if ($condition !== '') {
                return Str::finish(Str::ucfirst(Str::lower($condition)), '.');
            }
        }

        $summary = $this->quickSummary('en')[0] ?? '';
        $isRawPagasaDump = $summary === ''
            || (bool) preg_match('/\b(?:Region\s*(?:4A|IV-?A)|WEATHER\s+CONDITIONS|Forecast\s+Rainfall|Relative\s+Humidity)\b|:\s*\d+\s*[–-]\s*\d+|\bNo\.\s*$/i', $summary);

        if (! $isRawPagasaDump) {
            // The check above reads the English; what is shown is in the reader's language.
            return $this->locale === 'fil' ? ($this->quickSummary('fil')[0] ?? $summary) : $summary;
        }

        $clean = collect($this->farmEffects('en'))->first(
            fn (string $line): bool => ! preg_match('/\b(?:Region\s*(?:4A|IV-?A)|WEATHER\s+CONDITIONS|Forecast\s+Rainfall|Relative\s+Humidity)\b|:\s*\d+\s*[–-]\s*\d+|\bNo\.\s*$/i', $line)
        );

        return $clean ? self::localize($clean, $this->locale) : $this->t('effect_fallback');
    }

    /** "What to do": 1-3 simple, physical actions from AdvisoryActionRules (or explicit custom recommended_action). */
    public function farmerAction(?string $locale = null, ?string $cropStage = null): string
    {
        $lang = ($locale ?? $this->locale) === 'fil' ? 'fil' : 'en';
        $rawRecommended = trim((string) $this->advisory->recommended_action);
        $storedEn = data_get($this->advisory->metadata, 'actions_en');
        $rules = app(\App\Services\Advisories\AdvisoryActionRules::class);

        // Respect an explicit custom recommended_action (that differs from stored rule output and isn't the old vague line).
        if ($cropStage === null && $lang === 'en' && $rawRecommended !== ''
            && ! str_contains(strtolower($rawRecommended), 'check field moisture')
            && (! is_array($storedEn) || $rawRecommended !== $rules->toActionString($storedEn))) {
            foreach ($this->sentences($rawRecommended) as $sentence) {
                if (preg_match(self::ACTION_START, $sentence)) {
                    return PlainAdvisoryWords::step($this->rainIsNear ? $rules::whileRainIsNear([$sentence])[0] : $sentence);
                }
            }
        }

        return $rules->toActionString($this->actions($lang, $cropStage));
    }

    public function isModelGenerated(): bool
    {
        return strcasecmp((string) $this->advisory->source, 'iClimate Python Analytics') === 0
            || data_get($this->advisory->metadata, 'processor') === 'python';
    }

    public function modelDisclaimer(?string $locale = null): ?string
    {
        if (! $this->isModelGenerated()) {
            return null;
        }

        $lang = ($locale ?? $this->locale) === 'fil' ? 'fil' : 'en';

        return $lang === 'fil'
            ? 'Pinagmulan: iClimate model (iClimate Python Analytics). Maaaring magkamali ang gabay ng modelo — tiyakin ayon sa aktwal na lagay ng bukid.'
            : 'Source: iClimate model (iClimate Python Analytics). Model-generated guidance can make mistakes — verify with actual field conditions.';
    }

    public function farmerSourceLabel(): string
    {
        return match (true) {
            $this->isPagasa() => 'PAGASA',
            $this->isModelGenerated() => 'iClimate Python Analytics (iClimate Model)',
            stripos((string) $this->advisory->source, 'open-meteo') !== false => 'Open-Meteo + iClimate Local Guidance',
            stripos((string) $this->advisory->source, 'pagasa') !== false => 'Unverified source',
            default => $this->advisory->plainSourceLabel(),
        };
    }

    public function officialUrl(): ?string
    {
        if (! $this->isPagasa()) {
            return null;
        }

        return $this->advisory->source_url ?: (data_get($this->advisory->metadata, 'pagasa_source_url') ?: null);
    }

    /** Only levels that call for extra care are shown, so ordinary advice does not look alarming. */
    public function alertLevel(): ?array
    {
        return match ($this->advisory->severity) {
            PlantingAdvisory::SEVERITY_MODERATE => ['label' => $this->t('alert.moderate'), 'tone' => 'watch'],
            PlantingAdvisory::SEVERITY_HIGH => ['label' => $this->t('alert.high'), 'tone' => 'danger'],
            PlantingAdvisory::SEVERITY_CRITICAL => ['label' => $this->t('alert.critical'), 'tone' => 'danger'],
            default => null,
        };
    }

    /** The title a farmer reads: automatic advisories in plain words, any other title as written (or translated). */
    public function farmerTitle(): string
    {
        return $this->locale === 'fil' ? $this->advisory->localTitle('fil') : PlainAdvisoryWords::title((string) $this->advisory->title);
    }

    /** 1–3 short sentences: the advisory summary without system prefixes, in plain words where they are known. */
    public function quickSummary(?string $locale = null): array
    {
        $locale = ($locale ?? $this->locale) === 'fil' ? 'fil' : 'en';
        $summary = $this->stripPrefix($this->advisory->displaySummary());
        if ($this->isFromPagasa() && ($plain = PlainAdvisoryWords::outlook($summary, $locale) ?? PlainAdvisoryWords::pagasa($summary, $locale)) !== null) {
            return $this->sentences($plain);
        }

        $english = $this->sentences($summary);
        $shown = $locale === 'fil' ? $this->sentences($this->stripPrefix($this->advisory->localSummary('fil'))) : $english;

        return array_slice($this->plainLines($english, $shown, $locale), 0, 3);
    }

    private function isFromPagasa(): bool
    {
        return stripos((string) $this->advisory->source, 'pagasa') !== false;
    }

    /**
     * The shown lines with each known sentence in plain words. A Filipino line is matched to its English by position,
     * so a translation with a different number of sentences is left as it is unless every sentence is known.
     *
     * @param  string[]  $english
     * @param  string[]  $shown
     * @return string[]
     */
    private function plainLines(array $english, array $shown, string $locale): array
    {
        $plain = array_map(fn (string $line): ?string => PlainAdvisoryWords::sentence($line, $locale)
            ?? ($this->isFromPagasa() ? PlainAdvisoryWords::pagasa($line, $locale) : null), $english);
        if (count($english) !== count($shown)) {
            return $plain !== [] && ! in_array(null, $plain, true) ? $plain : $shown;
        }

        return array_map(fn (?string $line, string $original): string => $line ?? $original, $plain, $shown);
    }

    /** What the weather means for the field: the advisory's own situation lines, then the fixed explanations. */
    public function farmEffects(?string $locale = null): array
    {
        $locale = ($locale ?? $this->locale) === 'fil' ? 'fil' : 'en';
        // The kind of weather is read from the English; the lines shown are in the reader's language.
        [$situationEn] = $this->messageParts($this->advisory->displayMessage());
        [$situation] = $locale === 'fil' ? $this->messageParts($this->advisory->localMessage('fil')) : [$situationEn];
        $outlook = $this->isFromPagasa() && PlainAdvisoryWords::outlook($this->advisory->displaySummary(), 'en') !== null;
        $lines = $outlook ? [] : $this->without($this->plainLines($situationEn, $situation, $locale), $this->quickSummary($locale));

        $hazardText = implode(' ', [$this->advisory->title, $this->advisory->displaySummary(), implode(' ', $situationEn)]);
        $hazards = [];
        foreach (self::HAZARD_PATTERNS as $hazard => $pattern) {
            if (preg_match($pattern, $hazardText)) {
                $hazards[] = $hazard;
            }
        }
        // The stronger kind of rain already covers ordinary rain; "low rainfall" is dry weather, not rain.
        if (array_intersect($hazards, ['typhoon', 'heavy_rain', 'thunderstorm', 'dry'])) {
            $hazards = array_values(array_diff($hazards, ['rain']));
        }
        if (in_array('typhoon', $hazards, true)) {
            $hazards = array_values(array_diff($hazards, ['heavy_rain', 'wind']));
        }

        foreach (array_slice($hazards, 0, 2) as $hazard) {
            foreach (self::FARM_EFFECTS[$hazard] as $line) {
                $lines[] = self::localize($line, $locale);
            }
        }

        return $this->unique($lines);
    }

    /** What to do: 1-3 simple, physical actions (stored in metadata or computed via AdvisoryActionRules). */
    public function actions(?string $locale = null, ?string $cropStage = null): array
    {
        $actions = $this->plainActions($locale, $cropStage);

        return array_map(PlainAdvisoryWords::step(...), $this->rainIsNear ? \App\Services\Advisories\AdvisoryActionRules::whileRainIsNear($actions) : $actions);
    }

    /** @return list<string> */
    private function plainActions(?string $locale = null, ?string $cropStage = null): array
    {
        $lang = ($locale ?? $this->locale) === 'fil' ? 'fil' : 'en';
        $stored = data_get($this->advisory->metadata, 'actions_'.$lang);

        // iClimate's own rule advice is worked out again from its text, so a fix to the rules reaches advice already posted.
        if ($cropStage === null && is_array($stored) && $stored !== [] && $this->advisory->advisory_rule_id === null) {
            return array_slice(array_values(array_filter(array_map('strval', $stored))), 0, 3);
        }

        return app(\App\Services\Advisories\AdvisoryActionRules::class)
            ->forAdvisory($this->advisory, $lang, $cropStage);
    }

    /** Short safety reminder that replaces the long disclaimer. */
    public function importantNote(): array
    {
        return [
            $this->t($this->isPagasa() ? 'note.pagasa' : 'note.forecast'),
            $this->t('note.official'),
        ];
    }

    /**
     * The four weather values with farmer-friendly labels. Values are passed through unchanged;
     * a missing value stays missing (null) and is shown as "Not available".
     *
     * @param  array<int, array{key: string, value: ?string, detail: ?string}>  $rows
     */
    public static function weatherCards(array $rows): array
    {
        $labels = [
            'rainfall' => ['Expected Rain', 'Expected during this advisory'],
            'probability' => ['Chance of Rain', 'Chance that rain may occur'],
            'temperature' => ['Highest Temperature', 'Hottest it may get'],
            'wind' => ['Wind Speed', 'Highest steady wind expected'],
        ];

        $cards = [];
        foreach ($rows as $row) {
            [$label, $note] = $labels[$row['key']] ?? [$row['label'], null];
            if ($row['key'] === 'wind' && preg_match('/gusts up to ([\d.]+ km\/h)/', (string) $row['detail'], $gust)) {
                $note = 'Short gusts may reach '.$gust[1];
            }
            $cards[] = ['key' => $row['key'], 'label' => $label, 'value' => $row['value'], 'note' => $row['value'] === null ? null : $note];
        }

        return $cards;
    }

    /** One or two plain sentences about where the weather numbers come from and any limits on them. */
    public static function weatherNotes(array $wx): array
    {
        $notes = [];
        $messages = implode(' ', $wx['messages'] ?? []);

        if (($wx['status'] ?? null) === 'snapshot') {
            $notes[] = 'This is the forecast saved when this advice was made.';
        }
        if (! empty($wx['stale']) && ! empty($wx['updated'])) {
            $notes[] = 'A new forecast could not be loaded just now, so the last one is shown (from '
                .Carbon::parse($wx['updated'])->timezone('Asia/Manila')->format('M j, g:i A').').';
        }
        if (str_contains($messages, 'only part') || str_contains($messages, 'ends before')) {
            $notes[] = 'The forecast covers only part of this advisory’s dates.';
        }
        if (! empty($wx['window_note'])) {
            $notes[] = 'This advice has no end date, so the next 24 hours are shown.';
        }

        return $notes;
    }

    /* ------------------------------------------------------------------ text helpers */

    /** @return array{0: string[], 1: string[]} [situation sentences, farm guidance sentences] */
    private function messageParts(?string $message = null): array
    {
        $situation = [];
        $guidance = [];

        foreach (preg_split('/\R+/u', $message ?? $this->advisory->displayMessage()) as $line) {
            $line = trim(preg_replace('/^[\s•·\-\*\?]+/u', '', $line));
            if ($line === '' || preg_match('/^Official PAGASA .*Advisory for/i', $line)) {
                continue;
            }

            if (preg_match('/^(Weather Situation|Farm Guidance|Details|Source|Kalagayan ng Panahon|Gabay sa Bukid|Detalye|Pinagmulan)\s*:\s*(.*)$/iu', $line, $match)) {
                $label = mb_strtolower($match[1]);
                if (in_array($label, ['weather situation', 'kalagayan ng panahon'], true)) {
                    array_push($situation, ...$this->sentences($match[2]));
                } elseif (in_array($label, ['farm guidance', 'gabay sa bukid'], true)) {
                    array_push($guidance, ...$this->sentences($match[2]));
                }

                // "Details" is a raw copy of the PAGASA web page and "Source" is shown in its own section.
                continue;
            }

            foreach ($this->sentences($this->stripPrefix($line)) as $sentence) {
                // System notes about the forecast window and how the advisory was generated.
                if (preg_match('/^(Forecast period|Forecast indicators|Horizon|Saklaw ng forecast|Saklaw)\s*:|^This advisory is generated from|^Ginawa ang payong ito mula/iu', $sentence)) {
                    continue;
                }
                $situation[] = $sentence;
            }
        }

        return [$situation, $guidance];
    }

    private function stripPrefix(string $text): string
    {
        return trim(preg_replace('/^(PAGASA (Update|Notice|Warning|Alert)|(?:\d+-Day|24-Hour|Hourly Update|Forecast) outlook|Pananaw \([^)]*\))\s*:\s*/iu', '', trim($text)));
    }

    /** @return string[] */
    private function sentences(string $text): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return [];
        }

        $parts = preg_split('/(?<=[.!?])\s+(?=[A-Z0-9"“(])/u', $text);

        return array_values(array_filter(array_map(function (string $part) {
            $part = trim($part);

            return $part === '' || preg_match('/[.!?]$/', $part) ? $part : $part.'.';
        }, $parts)));
    }

    private function key(string $sentence): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower($sentence));
    }

    /** @return string[] */
    private function unique(array $lines): array
    {
        $seen = [];
        $out = [];
        foreach ($lines as $line) {
            $key = $this->key($line);
            if ($key !== '' && ! isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $line;
            }
        }

        return $out;
    }

    /** @return string[] */
    private function without(array $lines, array $remove): array
    {
        $removeKeys = array_map(fn ($line) => $this->key($line), $remove);

        return array_values(array_filter($lines, fn ($line) => ! in_array($this->key($line), $removeKeys, true)));
    }
}
