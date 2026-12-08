<?php

namespace App\Services\AI;

use App\Models\User;
use App\Support\LianBarangays;
use Illuminate\Support\Arr;

class IntentClassifierService
{
    public const GREETING = 'greeting';

    public const GENERAL_CHAT = 'general_chat';

    public const CURRENT_WEATHER = 'current_weather';

    public const WEATHER_FORECAST = 'weather_forecast';

    public const WEATHER_PREDICTION = 'weather_prediction';

    public const RICE_YIELD_PREDICTION = 'rice_yield_prediction';

    public const PLANTING_RECOMMENDATION = 'planting_recommendation';

    public const IRRIGATION_RECOMMENDATION = 'irrigation_recommendation';

    public const CLIMATE_RISK = 'climate_risk';

    public const WEATHER_ADVISORY = 'weather_advisory';

    public const SYSTEM_HELP = 'system_help';

    public const PROFILE_ACCOUNT = 'profile_account';

    public const COMMUNITY = 'community';

    public const REPORTS = 'reports';

    public const UNKNOWN = 'unknown';

    private const SUPPORTED_INTENTS = [
        self::GREETING,
        self::GENERAL_CHAT,
        self::CURRENT_WEATHER,
        self::WEATHER_FORECAST,
        self::WEATHER_PREDICTION,
        self::RICE_YIELD_PREDICTION,
        self::PLANTING_RECOMMENDATION,
        self::IRRIGATION_RECOMMENDATION,
        self::CLIMATE_RISK,
        self::WEATHER_ADVISORY,
        self::SYSTEM_HELP,
        self::PROFILE_ACCOUNT,
        self::COMMUNITY,
        self::REPORTS,
        self::UNKNOWN,
    ];

    public function __construct(
        private readonly GroqChatService $groq,
        private readonly IntentDetectionService $fallbackDetector,
    ) {}

    /**
     * Local rules first, Groq only for what the rules cannot place.
     *
     * @return array{intent:string,confidence:float,entities:array<string,mixed>,source:string,missing:array<int,string>,requires_clarification:bool}
     */
    public function classify(User $user, string $question, string $language, array $memory = []): array
    {
        $local = $this->classifyLocal($question, $memory);

        if (! $this->needsLlm($local)) {
            return $local;
        }

        return $this->classifyWithLlm($user, $question, $language, $memory) ?? $local;
    }

    /**
     * Rule-based classification: instant, no network.
     *
     * @return array{intent:string,confidence:float,entities:array<string,mixed>,source:string,missing:array<int,string>,requires_clarification:bool}
     */
    public function classifyLocal(string $question, array $memory = []): array
    {
        return $this->preflight($question) ?? $this->fallbackClassification($question, $memory);
    }

    /**
     * Whether the rules left the message unplaced, so asking Groq is worth
     * its wait. A message the rules already know is ambiguous is answered with
     * a clarifying question instead.
     *
     * @param  array{intent:string,requires_clarification:bool}  $local
     */
    public function needsLlm(array $local): bool
    {
        return $local['intent'] === self::GENERAL_CHAT
            || ($local['intent'] === self::UNKNOWN && ! $local['requires_clarification']);
    }

    /**
     * Groq's structured classification, or null when Groq is unavailable,
     * slow, or not confident enough.
     *
     * @return array{intent:string,confidence:float,entities:array<string,mixed>,source:string,missing:array<int,string>,requires_clarification:bool}|null
     */
    public function classifyWithLlm(User $user, string $question, string $language, array $memory = []): ?array
    {
        $llm = $this->groq->classifyIntent($user, $question, $language, $memory);

        if ($llm && $this->validIntent((string) $llm['intent']) && (float) $llm['confidence'] >= 0.75) {
            return [
                'intent' => (string) $llm['intent'],
                'confidence' => (float) $llm['confidence'],
                'entities' => $this->normalizeEntities((array) ($llm['entities'] ?? []), $question),
                'source' => 'llm_structured_classifier',
                'missing' => array_values((array) ($llm['missing'] ?? [])),
                'requires_clarification' => (bool) ($llm['requires_clarification'] ?? false),
            ];
        }

        return null;
    }

    /**
     * Keep tiny assistant-control messages local so they do not require an LLM
     * classification call.
     *
     * @return array{intent:string,confidence:float,entities:array<string,mixed>,source:string,missing:array<int,string>,requires_clarification:bool}|null
     */
    private function preflight(string $question): ?array
    {
        $text = str($question)->lower()->toString();

        // Keep simple greetings local; they must never enter weather or
        // prediction handling.
        if (preg_match('/^\s*(?:hi|hello|hey|hoy|kumusta|kamusta|good\s+morning|good\s+afternoon|good\s+evening)(?:\s+(?:there|po|ka|kayo))?\s*[!,.?]*\s*$/iu', $text) === 1) {
            return [
                'intent' => self::GREETING,
                'confidence' => 1.0,
                'entities' => [],
                'source' => 'local_greeting_preflight',
                'missing' => [],
                'requires_clarification' => false,
            ];
        }

        // "sino ka"/"ano ka" are checked with word boundaries, not plain
        // substring matching — "ano ka" is otherwise a false-positive
        // substring of unrelated text like "paano kaba" ("p-AANO KA-ba"),
        // which would misfire this identity-question shortcut.
        $isLanguageCapabilityAsk = str($text)->contains([
            'tagalog',
            'filipino',
            'pilipino',
            'english',
            'ingles',
        ]) && ! $this->looksLikeFarmingTopic($text) && ! $this->looksLikeAdvisory($text);

        if (preg_match('/\b(sino|ano)\s+ka\b/u', $text) === 1 || $isLanguageCapabilityAsk || str($text)->contains([
            'who are you',
            'what are you',
        ])) {
            return [
                'intent' => self::SYSTEM_HELP,
                'confidence' => 1.0,
                'entities' => $this->normalizeEntities([], $question),
                'source' => 'local_control_preflight',
                'missing' => [],
                'requires_clarification' => false,
            ];
        }

        return null;
    }

    /**
     * @return array{intent:string,confidence:float,entities:array<string,mixed>,source:string,missing:array<int,string>,requires_clarification:bool}
     */
    private function fallbackClassification(string $question, array $memory): array
    {
        $text = str($question)->lower()->toString();
        $detected = $this->fallbackDetector->detect($question, $memory);
        $intent = $this->mapLegacyIntent((string) $detected['intent'], $text);

        // Variety questions ("ano magandang itanim na variety sa farm ko") must
        // route to the LLM + DB variety catalog even when they also say itanim/plant.
        if ($this->looksLikeVarietyQuestion($text)) {
            $intent = self::GENERAL_CHAT;
        }

        // The keyword cascade below exists to catch cases the legacy
        // detector handles poorly (e.g. distinguishing "current weather"
        // from "forecast"). It must not run once the legacy detector has
        // already landed on a specific, unambiguous intent — otherwise
        // incidental keyword overlap silently reroutes a correct
        // classification into an unrelated one. Concretely: "Should I
        // plant rice THIS WEEK?" is unambiguously a planting question, but
        // without this guard it gets reclassified as a weather forecast
        // request purely because it contains "this week"; "how do you
        // PREDICT WEATHER?" is a meta/about-the-system question, not an
        // actual prediction request, but contains a phrase the cascade
        // treats as a weather-prediction trigger.
        $protectedFromCascade = [
            self::PLANTING_RECOMMENDATION,
            self::IRRIGATION_RECOMMENDATION,
            self::SYSTEM_HELP,
            self::PROFILE_ACCOUNT,
            self::COMMUNITY,
            self::REPORTS,
        ];

        if (! $this->looksLikeVarietyQuestion($text) && ! in_array($intent, $protectedFromCascade, true)) {
            if ($this->looksLikePlantingAction($text)) {
                $intent = self::PLANTING_RECOMMENDATION;
            } elseif ($this->looksLikeIrrigationAction($text)) {
                $intent = self::IRRIGATION_RECOMMENDATION;
            } elseif ($this->looksLikeAdvisory($text)) {
                $intent = self::WEATHER_ADVISORY;
            } elseif ($this->looksLikeFarmingTopic($text) && ! $this->containsPredictionWord($text)) {
                $intent = self::GENERAL_CHAT;
            } elseif ($this->looksLikeFieldSafety($text)) {
                // "Is it safe to work on my farm today?" is answered from today's real weather, not a model.
                $intent = self::CURRENT_WEATHER;
            } elseif ($this->looksLikeAmbiguousPrediction($text)) {
                $intent = self::UNKNOWN;
            } elseif ($this->looksLikeYieldPrediction($text)) {
                $intent = self::RICE_YIELD_PREDICTION;
            } elseif ($this->looksLikeRisk($text)) {
                $intent = self::CLIMATE_RISK;
            } elseif ($this->looksLikeCurrentWeather($text) || $this->asksAboutConditionsWithoutPeriod($text)) {
                $intent = self::CURRENT_WEATHER;
            } elseif ($this->looksLikeApiForecast($text)) {
                $intent = self::WEATHER_FORECAST;
            } elseif ($this->looksLikeMonthlyModelPrediction($text)) {
                $intent = self::WEATHER_PREDICTION;
            } elseif ($this->looksLikeAdvisory($text)) {
                $intent = self::WEATHER_ADVISORY;
            }
        }

        $pendingIntent = (string) data_get($memory, 'pending_intent', '');
        if ($pendingIntent !== '' && $this->extractArea($question, allowBareNumber: true) !== null) {
            $intent = $pendingIntent;
        }

        return [
            'intent' => $intent,
            'confidence' => ((float) ($detected['confidence'] ?? 65)) / 100,
            'entities' => $this->normalizeEntities([], $question, $pendingIntent !== ''),
            'source' => 'local_semantic_fallback',
            'missing' => [],
            'requires_clarification' => $intent === self::UNKNOWN && $this->containsPredictionWord($text),
        ];
    }

    private function mapLegacyIntent(string $legacyIntent, string $text): string
    {
        return match ($legacyIntent) {
            IntentDetectionService::WEATHER_PREDICTION => self::WEATHER_PREDICTION,
            IntentDetectionService::RICE_YIELD_PREDICTION => self::RICE_YIELD_PREDICTION,
            IntentDetectionService::PLANTING_RECOMMENDATION => self::PLANTING_RECOMMENDATION,
            IntentDetectionService::IRRIGATION_RECOMMENDATION => self::IRRIGATION_RECOMMENDATION,
            IntentDetectionService::CLIMATE_RISK => self::CLIMATE_RISK,
            IntentDetectionService::FARMING_ADVISORY => $this->looksLikeAdvisory($text) ? self::WEATHER_ADVISORY : self::GENERAL_CHAT,
            IntentDetectionService::ANNOUNCEMENT => self::COMMUNITY,
            IntentDetectionService::NOTIFICATION => self::SYSTEM_HELP,
            IntentDetectionService::CALENDAR => self::SYSTEM_HELP,
            IntentDetectionService::USER_PROFILE => self::PROFILE_ACCOUNT,
            IntentDetectionService::SYSTEM_HELP => self::SYSTEM_HELP,
            IntentDetectionService::BARANGAY_INFO => self::CLIMATE_RISK,
            IntentDetectionService::MAO_REPORTS => self::REPORTS,
            IntentDetectionService::IT_SYSTEM_STATUS => self::SYSTEM_HELP,
            default => self::GENERAL_CHAT,
        };
    }

    private function looksLikeCurrentWeather(string $text): bool
    {
        if (str($text)->contains([
            'right now',
            'now',
            'current weather',
            'current temperature',
            'weather today',
            'temperature today',
            'humidity now',
            'is it raining',
            'umuulan ba ngayon',
            'panahon ngayon',
        ])) {
            return true;
        }

        // A plain "what is the weather (in Binubusan)?" asks about now, unless it names a later day or a month.
        return str($text)->contains(["what is the weather", "what's the weather", 'how is the weather', 'ano ang panahon', 'anong panahon', 'kumusta ang panahon'])
            && ! $this->looksLikeApiForecast($text)
            && ! $this->looksLikeMonthlyModelPrediction($text);
    }

    private function looksLikeFieldSafety(string $text): bool
    {
        return str($text)->contains([
            'safe to work', 'safe to go to the farm', 'safe to go to the field', 'safe to farm', 'okay to work in the field', 'ok to work in the field',
            'ligtas bang magtrabaho', 'ligtas bang pumunta sa bukid', 'ligtas ba sa bukid', 'ligtas bang magbukid',
        ]);
    }

    /**
     * A plain question about the weather/conditions ("What is the weather in San Diego?", "Kamusta ang panahon
     * sa San Diego?", "Umuulan ba sa San Diego?") with no future period is about the weather now. Wording with
     * a short-term period (tomorrow, later, next week) stays a forecast, a month or "monthly" stays the monthly
     * prediction, and advisory/warning questions stay advisories.
     */
    private function asksAboutConditionsWithoutPeriod(string $text): bool
    {
        $asksAboutConditions = preg_match('/\b(?:what|how)(?:\s+is|[\'’]s|s)?\s+(?:the\s+)?(?:weather|temperature|humidity|panahon)\b/u', $text) === 1
            || preg_match('/^\W*(?:the\s+)?weather\s+(?:in|at|sa|for)\b/u', $text) === 1
            || preg_match('/\b(?:kamusta|kumusta|ano)\s+(?:na\s+)?(?:ang\s+)?panahon\b/u', $text) === 1
            || preg_match('/\b(?:umuulan|mainit|maulan|mahangin|maalinsangan|malamig)\s+ba\b/u', $text) === 1
            || preg_match('/\bis\s+it\s+(?:raining|hot|humid|windy|sunny|cloudy)\b/u', $text) === 1;

        return $asksAboutConditions
            && ! $this->looksLikeApiForecast($text)
            && ! $this->looksLikeMonthlyModelPrediction($text)
            && ! $this->looksLikeAdvisory($text);
    }

    private function looksLikeRisk(string $text): bool
    {
        return str($text)->contains(['risk', 'high risk', 'severe risk', 'heat map', 'heatmap', 'panganib', 'flood', 'drought', 'baha', 'tagtuyot']);
    }

    private function looksLikeApiForecast(string $text): bool
    {
        return str($text)->contains([
            'tomorrow',
            'later',
            'next week',
            'next few days',
            'mamaya',
            'this week',
            'weekend',
            '7-day',
            '7 day',
            'forecast',
            'bukas',
            'linggo',
        ]) && ! $this->looksLikeMonthlyModelPrediction($text);
    }

    private function looksLikeMonthlyModelPrediction(string $text): bool
    {
        return str($text)->contains([
            'predict rainfall',
            'rainfall prediction',
            'predict weather',
            'weather prediction',
            'predict next month',
            'what rainfall does the model predict',
            'use the weather prediction model',
            'what does iclimate predict for rainfall',
            'next month',
            'monthly',
            'trained model',
            'model predict',
            'model estimate',
            'september',
            'october',
            'november',
            'december',
            'january',
            'february',
            'march',
            'april',
            'may',
            'june',
            'july',
            'august',
            'susunod na buwan',
        ]);
    }

    private function looksLikeYieldPrediction(string $text): bool
    {
        return str($text)->contains([
            'predict my rice yield',
            'predict rice yield',
            'rice yield',
            'yield for',
            'yield',
            'tons per hectare',
            'tons/ha',
            'estimate my harvest',
            'estimate my yield',
            'estimate my production',
            'harvest',
            'production',
            'aanihin',
        ]) || preg_match('/\b(ani|anihan)\b/u', $text) === 1;   // whole words: "ani" is also inside "magtanim"
    }

    /**
     * An explicit "should I plant" style question is unambiguous even when
     * it's also full of supporting weather numbers (rainfall/temperature/
     * humidity) that would otherwise outweigh it in the legacy detector's
     * keyword scoring, or contains an incidental forecast-lookalike phrase
     * like "this week". Checked before every other cascade branch.
     */
    private function looksLikePlantingAction(string $text): bool
    {
        return str($text)->contains([
            'should i plant', 'can i plant', 'good time to plant',
            'dapat ba akong magtanim', 'dapat bang magtanim', 'puwede na ba magtanim', 'pwede na ba magtanim', 'puwede bang magtanim', 'pwede bang magtanim',
        ]);
    }

    private function looksLikeIrrigationAction(string $text): bool
    {
        return str($text)->contains(['should i irrigate', 'dapat ba akong magpatubig', 'dapat bang magpatubig']);
    }

    private function looksLikeAmbiguousPrediction(string $text): bool
    {
        return $this->containsPredictionWord($text)
            && ! $this->looksLikeYieldPrediction($text)
            && ! $this->looksLikeMonthlyModelPrediction($text)
            && ! $this->looksLikeApiForecast($text)
            && ! $this->looksLikeCurrentWeather($text)
            && ! $this->looksLikeRisk($text);
    }

    private function containsPredictionWord(string $text): bool
    {
        return str($text)->contains(['predict', 'prediction', 'estimate', 'model']);
    }

    private function looksLikeAdvisory(string $text): bool
    {
        return str($text)->contains(['advisory', 'advisories', 'warning', 'alert', 'babala', 'pagasa', 'typhoon', 'bagyo', 'storm', 'signal']);
    }

    public function looksLikeVarietyQuestion(string $text): bool
    {
        return str($text)->contains([
            'variety', 'varieties', 'binhi', 'klase ng palay', 'anong palay', 'nsic',
        ]) || preg_match('/\brc\s*\d*\b/u', $text) === 1;
    }

    public function looksLikeFarmingTopic(string $text): bool
    {
        return $this->looksLikeVarietyQuestion($text) || str($text)->contains([
            'seedling', 'punla', 'seed',
            'land prep', 'paghahanda ng lupa', 'puddling', 'araro', 'suyod',
            'water management', 'fertilizer', 'abono', 'pataba', 'urea',
            'pest', 'pests', 'disease', 'diseases', 'peste', 'sakit', 'kuhol',
            'tungro', 'blb', 'blast', 'stem borer', 'bph', 'glh', 'insekto', 'damo', 'weeds',
            'drying', 'storage', 'pagpapatuyo', 'pag-iimbak', 'bodega',
            'rice farming', 'pagpapalayan', 'pagsasaka', 'palay',
            'how to harvest', 'paano mag-ani', 'kailan mag-ani', 'harvesting',
        ]);
    }

    private function validIntent(string $intent): bool
    {
        return in_array($intent, self::SUPPORTED_INTENTS, true);
    }

    /**
     * @param  array<string, mixed>  $entities
     * @return array<string, mixed>
     */
    private function normalizeEntities(array $entities, string $question, bool $allowBareArea = false): array
    {
        if (($area = $this->extractArea($question, $allowBareArea)) !== null) {
            $entities['area'] = $area;
        }

        $text = str($question)->lower()->toString();

        foreach (LianBarangays::all() as $barangay) {
            if (str_contains($text, strtolower($barangay))) {
                $entities['barangay'] = $barangay;
                break;
            }
        }

        if (str_contains($text, 'wet season') || str_contains($text, 'tag-ulan')) {
            $entities['season'] = 'Wet';
        } elseif (str_contains($text, 'dry season') || str_contains($text, 'tag-init')) {
            $entities['season'] = 'Dry';
        }

        if (str_contains($text, 'next month') || str_contains($text, 'susunod na buwan')) {
            $entities['target_period'] = 'next_month';
        } elseif (preg_match('/\b(next week|susunod na linggo|sa isang linggo)\b/u', $text)) {
            // TC-AI-014 (2026-12-08): "next week" is answered from next week's days only, never from today.
            $entities['target_period'] = 'next_week';
        } elseif (str_contains($text, 'tomorrow') || str_contains($text, 'bukas')) {
            $entities['target_period'] = 'tomorrow';
        } elseif (($day = self::namedDay($text)) !== null) {
            // TC-AI-014 (2026-12-08): "December 25, 2026" is answered for that day (or says there is no forecast for it).
            $entities['target_day'] = $day;
            $entities['target_date'] = substr($day, 0, 8).'01';
        } elseif (($named = self::namedMonth($text)) !== null) {
            // SQA 2026-12-05 (TC-AI-014): "June 2027" / "Hunyo" is answered for that month, never for next month.
            $entities['target_date'] = $named;
        } elseif (($ahead = self::monthsAhead($text)) !== null) {
            // TC-AI-014 (2026-12-08): "in 3 months" is that month, not next month.
            $entities['target_date'] = \App\Support\BusinessClock::now()->toImmutable()->startOfMonth()->addMonthsNoOverflow($ahead)->format('Y-m-01');
        } elseif (($year = self::namedYear($text)) !== null) {
            // TC-AI-014 (2026-12-08): a whole year ("2028", "next year") has no single monthly figure.
            $entities['target_year'] = $year;
        }

        return Arr::where($entities, fn ($value) => $value !== null && $value !== '');
    }

    /**
     * A calendar day named in the question ("December 25, 2026", "25 December", "Hunyo 5"), as Y-m-d, or null. Without
     * a year it is the next such day (today counts).
     */
    public static function namedDay(string $text): ?string
    {
        $months = 'january|enero|february|pebrero|march|marso|april|abril|may|mayo|june|hunyo|july|hulyo|august|agosto|september|setyembre|october|oktubre|november|nobyembre|december|disyembre';
        $day = $name = $year = null;
        if (preg_match('/\b('.$months.')\s+(\d{1,2})(?:st|nd|rd|th)?\b(?:,?\s+(\d{4}))?/iu', $text, $m)) {
            [$name, $day, $year] = [$m[1], (int) $m[2], isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null];
        } elseif (preg_match('/\b(\d{1,2})(?:st|nd|rd|th)?\s+(?:(?:of|ng)\s+)?('.$months.')\b(?:,?\s+(\d{4}))?/iu', $text, $m)) {
            [$name, $day, $year] = [$m[2], (int) $m[1], isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null];
        }
        if ($name === null || $day < 1 || $day > 31) {
            return null;
        }
        $month = self::namedMonth(mb_strtolower($name).' '.($year ?? ''));
        if ($month === null) {
            return null;
        }
        $first = \Carbon\CarbonImmutable::parse($month);
        if ($day > $first->daysInMonth) {
            return null;
        }
        $date = $first->setDay($day);
        if ($year === null && $date->lessThan(\App\Support\BusinessClock::today())) {
            $date = $date->addYearNoOverflow();
        }

        return $date->format('Y-m-d');
    }

    /** "in 3 months" / "3 months from now" / "pagkalipas ng 3 buwan" / "sa loob ng 3 buwan" as 3, or null. */
    public static function monthsAhead(string $text): ?int
    {
        if (preg_match('/\b(?:in|after)\s+(\d{1,2})\s+months?\b|\b(\d{1,2})\s+months?\s+(?:from now|ahead|later)\b|\b(?:pagkalipas ng|sa loob ng|makalipas ang)\s+(\d{1,2})\s+buwan\b/iu', $text, $m)) {
            $n = (int) ($m[1] ?: ($m[2] ?? '') ?: ($m[3] ?? 0));

            return $n > 0 ? $n : null;
        }

        return null;
    }

    /** A year asked about without a month ("in 2028", "next year", "susunod na taon"), or null. */
    public static function namedYear(string $text): ?int
    {
        $now = \App\Support\BusinessClock::now()->toImmutable();
        if (preg_match('/\b(next year|susunod na taon|sa isang taon|sa susunod na taon)\b/u', $text)) {
            return $now->year + 1;
        }
        if (preg_match('/\b(this year|ngayong taon)\b/u', $text)) {
            return $now->year;
        }
        if (preg_match('/\b(20\d{2})\b/', $text, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * The first month named in the question (English or Filipino), as Y-m-01. Without a year it is the next such month
     * (this month counts). "May"/"mayo" alone are also everyday words ("may I", "may ulan"), so they need a year or "in".
     */
    public static function namedMonth(string $text): ?string
    {
        $months = [
            'january' => 1, 'enero' => 1, 'february' => 2, 'pebrero' => 2, 'march' => 3, 'marso' => 3, 'april' => 4, 'abril' => 4,
            'june' => 6, 'hunyo' => 6, 'july' => 7, 'hulyo' => 7, 'august' => 8, 'agosto' => 8, 'september' => 9, 'setyembre' => 9,
            'october' => 10, 'oktubre' => 10, 'november' => 11, 'nobyembre' => 11, 'december' => 12, 'disyembre' => 12,
            'may' => 5, 'mayo' => 5,
        ];
        if (! preg_match_all('/\b('.implode('|', array_keys($months)).')\b(?:\s+(\d{4}))?/iu', $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return null;
        }
        foreach ($found as $match) {
            $name = mb_strtolower($match[1][0]);
            $year = isset($match[2]) && $match[2][0] !== '' ? (int) $match[2][0] : null;
            if (in_array($name, ['may', 'mayo'], true) && $year === null && ! preg_match('/\b(in|of|sa|ng)\s+$/iu', substr($text, 0, $match[1][1]))) {
                continue;
            }
            $now = \App\Support\BusinessClock::now()->toImmutable()->startOfMonth();
            $date = $now->setDate($year ?? $now->year, $months[$name], 1);
            if ($year === null && $date->lessThan($now)) {
                $date = $date->addYear();
            }

            return $date->format('Y-m-01');
        }

        return null;
    }

    private function extractArea(string $question, bool $allowBareNumber = false): ?float
    {
        if (preg_match('/\b(\d+(?:\.\d+)?)\s*(?:ha|hectare|hectares|ektarya|hektarya)\b/i', $question, $match)) {
            return round((float) $match[1], 2);
        }

        if ($allowBareNumber && preg_match('/^\s*(\d+(?:\.\d+)?)\s*$/', $question, $match)) {
            return round((float) $match[1], 2);
        }

        return null;
    }
}
