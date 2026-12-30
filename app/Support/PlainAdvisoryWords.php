<?php

namespace App\Support;

/**
 * Advisory sentences in everyday words (2026-12-30, owner request), English and Filipino.
 *
 * Only what farmers read on the list and popup changes. The saved advisory, the full page and the PAGASA link keep the
 * original words. A text that is not recognised, or that names a typhoon, a wind signal or a warning level, returns
 * null and is shown as written.
 */
class PlainAdvisoryWords
{
    /** Sentences iClimate writes itself (AdvisoryRuleEngine and the analytics run). Matching ignores case. */
    private const SENTENCES = [
        'Heavy rainfall is expected in the near-term forecast window.' => ['Heavy rain is expected soon.', 'Inaasahan ang malakas na ulan sa lalong madaling panahon.'],
        'Heavy rainfall appears within the checked forecast outlook.' => ['Heavy rain may come in the next days.', 'Maaaring umulan nang malakas sa mga susunod na araw.'],
        'Severe rainfall conditions may increase flooding risk in agricultural areas soon.' => ['Very heavy rain may flood farms soon.', 'Maaaring bahain agad ang mga bukid dahil sa napakalakas na ulan.'],
        'Severe rainfall signals appear in the checked forecast outlook and may increase flood risk.' => ['Very heavy rain may come in the next days and may cause floods.', 'Maaaring umulan nang napakalakas sa mga susunod na araw at bumaha.'],
        'High temperatures may affect field work and soil moisture.' => ['It will be hot, so your field may dry faster.', 'Magiging mainit, kaya maaaring mas mabilis matuyo ang bukid.'],
        'Strong winds may affect seedlings, farm structures, and harvested produce.' => ['Strong wind may damage seedlings, farm sheds and harvested palay.', 'Maaaring masira ng malakas na hangin ang punla, kubo at naaning palay.'],
        'Forecast conditions may support land preparation or planting activities.' => ['The weather may be good for preparing the field or planting.', 'Maaaring maganda ang panahon para maghanda ng bukid o magtanim.'],
        'Excessive rainfall may make planting activities risky.' => ['Too much rain may come, so planting now may be risky.', 'Maaaring sumobra ang ulan, kaya maaaring delikadong magtanim ngayon.'],
        'Low forecast rainfall and expected water loss may reduce field moisture.' => ['Little rain is expected, so your field may get dry.', 'Kaunti ang inaasahang ulan, kaya maaaring matuyo ang bukid.'],
        'Significant rainfall is expected, so irrigation may be delayed when field conditions allow.' => ['Rain is expected, so you may wait before watering your field.', 'Inaasahan ang ulan, kaya puwedeng ipagpaliban muna ang pagpapatubig.'],
        'No high-risk advisory rule was triggered for Lian, Batangas.' => ['No dangerous weather is seen for Lian.', 'Walang nakikitang mapanganib na panahon sa Lian.'],
        'No severe iClimate rule was triggered, but farmers should keep monitoring current Lian, Batangas weather.' => ['No dangerous weather is seen for Lian, but keep checking the weather.', 'Walang nakikitang mapanganib na panahon sa Lian, pero patuloy na tingnan ang panahon.'],
        'Continue monitoring because local field conditions can change.' => ['Keep checking your field because the weather can change.', 'Patuloy na tingnan ang bukid dahil maaaring magbago ang panahon.'],
        'Python analytics detected weather conditions that may affect farm operations.' => ['The weather may affect your farm work.', 'Maaaring makaapekto ang panahon sa trabaho sa bukid.'],
    ];

    /** Names of the automatic advisories, for farmers reading in English (the Filipino ones are in FarmerAdvisoryView). */
    private const TITLES = [
        'Heavy Rainfall Warning' => 'Heavy Rain Warning',
        'Severe Rainfall and Flooding Risk' => 'Very Heavy Rain, Floods Possible',
        'High Temperature Advisory' => 'Hot Weather',
        'Strong Wind Advisory' => 'Strong Wind',
        'Potentially Favorable Planting Conditions' => 'Weather May Be Good for Planting',
        'Consider Delaying Planting Activities' => 'You May Need to Wait Before Planting',
        'Supplemental Irrigation May Be Needed' => 'Your Field May Need Watering',
        'Consider Postponing Irrigation' => 'You May Wait Before Watering',
        'Consider Harvesting Before Expected Rainfall' => 'You May Harvest Before the Rain',
        'Delay Harvesting During Hazardous Weather' => 'Wait to Harvest Until It Is Safe',
        'Lian Weather Watch' => 'Lian Weather Watch',
    ];

    /** The "What to do" steps (AdvisoryActionRules, also saved with older advisories) in simpler English; the Filipino ones already are. */
    private const STEPS = [
        "Don't spray or fertilize if rain is near." => 'Do not spray or put fertilizer if it looks like rain.',
        'Go home if you hear thunder.' => 'Go home right away if you hear thunder.',
        'Check your field and water level.' => 'Look at your field and check the water.',
        'Keep canals clear of weeds.' => 'Remove the weeds in your canals.',
        'Keep canals clear so water can drain.' => 'Clean the canals so water can flow out.',
        'Pause spraying and store farm tools safely.' => 'Do not spray for now, and keep your tools in a safe place.',
        'Hold off on spraying until weather clears.' => 'Do not spray until the weather is good.',
        'Harvest mature palay now if you can.' => 'Harvest your ripe palay now if you can.',
        'Follow MAO and barangay warnings; evacuate if told.' => 'Listen to the MAO and barangay, and leave your home if they tell you to.',
        'Open the canals to drain the field.' => 'Open the canals to let the water out of the field.',
        'Water the field early morning or late afternoon.' => 'Water your field early in the morning or late in the afternoon.',
        'Keep water in the field during flowering.' => 'Keep water in the field while the palay is flowering.',
        'Rest in the shade at midday.' => 'Rest in the shade at noon.',
    ];

    public static function step(string $step): string
    {
        return self::STEPS[$step] ?? $step;
    }

    private const SPANS = ['Hourly Update' => 'Next Hours', '24-Hour' => 'Next 24 Hours', '7-Day' => 'Next 7 Days', '16-Day' => 'Next 16 Days'];

    /** Shown as written: these need PAGASA's exact words. */
    private const KEEP_AS_WRITTEN = '/typhoon|tropical|cyclone|\bsignal\b|warning level|\b(red|orange|yellow) (rainfall )?warning|storm surge|below[- ]normal|Relative Humidity|(?-i:WEATHER CONDITIONS)|\bbagyo\b/i';

    public static function sentence(string $english, string $locale): ?string
    {
        $key = strtolower(trim($english));
        foreach (self::SENTENCES as $original => $plain) {
            if (strtolower($original) === $key) {
                return $plain[$locale === 'fil' ? 1 : 0];
            }
        }

        return null;
    }

    /** An automatic advisory's title in plain English; any other title as it is. */
    public static function title(string $title): string
    {
        foreach (['' => ''] + self::SPANS as $span => $plainSpan) {
            $rest = $span === '' ? $title : (str_starts_with($title, $span.' ') ? substr($title, strlen($span) + 1) : null);
            if ($rest !== null && isset(self::TITLES[$rest])) {
                return self::TITLES[$rest].($span === '' ? '' : ' ('.$plainSpan.')');
            }
        }

        return $title;
    }

    /**
     * PAGASA's ten-day agricultural outlook for CALABARZON with its own numbers ("1 to 4 rainy days ..."). Batangas's
     * figures are used when given, else "Rest" (all but the named provinces), else the figure for the whole region.
     */
    public static function outlook(string $english, string $locale): ?string
    {
        if (! preg_match('/Forecast Rainfall \(mm\):\s*(.+?)\s*(?:Relative Humidity|$)/i', $english, $rainPart)) {
            return null;
        }
        preg_match('/Rainy Days \([^)]*\):\s*(.+?)\s*(?:Temperature|$)/i', $english, $dayPart);
        $range = function (string $part): ?array {
            foreach (['/\bBatangas:\s*(\d+)\s*[–-]\s*(\d+)/iu', '/\bRest:\s*(\d+)\s*[–-]\s*(\d+)/iu', '/^\s*(\d+)\s*[–-]\s*(\d+)/u'] as $pattern) {
                if (preg_match($pattern, $part, $m)) {
                    return [(int) $m[1], (int) $m[2]];
                }
            }

            return null;
        };
        $rain = $range($rainPart[1]);
        $days = $range($dayPart[1] ?? '');
        if ($rain === null) {
            return null;
        }
        $total = $locale === 'fil' ? "Kabuuang ulan: {$rain[0]} hanggang {$rain[1]} mm." : "Total rain: {$rain[0]} to {$rain[1]} mm.";
        if ($days === null) {
            return $total;
        }

        // The list shows the first sentence; the popup shows both.
        return ($locale === 'fil' ? "Maaaring umulan nang {$days[0]} hanggang {$days[1]} araw. " : "It may rain on {$days[0]} to {$days[1]} days. ").$total;
    }

    /**
     * One plain sentence for a PAGASA forecast text. Two periods in one text ("... Tonight ...") give the stronger one,
     * and when the text names places, only the sentences about Lian's area are read.
     */
    public static function pagasa(string $english, string $locale): ?string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $english));
        if ($text === '' || preg_match(self::KEEP_AS_WRITTEN, $text)) {
            return null;
        }
        $fil = $locale === 'fil';

        $local = array_filter(
            preg_split('/(?<=[.!?])\s+/', $text) ?: [],
            fn (string $s): bool => (bool) preg_match('/\b(Lian|Batangas|Calabarzon|southern luzon|rest of (the country|luzon)|(whole|entire) country)\b/i', $s)
        );
        if ($local === [] && preg_match('/\b(over|affecting|across)\b/i', $text)) {
            return null;   // about other places
        }
        $t = $local === [] ? $text : implode(' ', $local);

        $place = match (true) {
            (bool) preg_match('/\bLian\b/', $t) => $fil ? ' sa Lian' : ' in Lian',
            (bool) preg_match('/,\s*Batangas\b|\bBatangas\s*\(/', $t) => $fil ? ' sa ilang bahagi ng Batangas' : ' in parts of Batangas',
            (bool) preg_match('/\bBatangas\b/', $t) => $fil ? ' sa Batangas' : ' in Batangas',
            default => '',
        };
        $flood = match (true) {
            ! preg_match('/flood/i', $text) => '',
            (bool) preg_match('/landslide/i', $text) => $fil ? ', at posibleng baha at pagguho ng lupa' : ', with possible floods and landslides',
            default => $fil ? ', at posibleng baha' : ', with possible floods',
        };
        $thunder = (bool) preg_match('/thunder|lightning/i', $t);
        $rain = (bool) preg_match('/\brain|shower/i', $t);

        // Rain that needs care.
        if (preg_match('/occasional(ly)? heavy/i', $t)) {
            return ($fil ? 'Asahan ang ulan na lumalakas paminsan-minsan'.$place : 'Expect rain'.$place.' that is heavy at times').$flood.'.';
        }
        if (preg_match('/\bheavy\b|torrential|intense/i', $t) && $rain) {
            $parts = array_values(array_filter([
                $fil ? 'malakas na ulan' : 'heavy rain',
                $thunder ? ($fil ? 'kidlat' : 'lightning') : null,
                preg_match('/strong winds?|gust/i', $t) ? ($fil ? 'malakas na hangin' : 'strong wind') : null,
            ]));
            $last = array_pop($parts);
            $list = $parts === [] ? $last : implode(', ', $parts).($fil ? ' at ' : ' and ').$last;

            return ($fil ? 'Asahan ang ' : 'Expect ').$list.$place.$flood.'.';
        }
        if ($flood !== '') {
            return null;   // floods without heavy rain: keep the exact words
        }
        if (preg_match('/light to moderate/i', $t) && $rain) {
            return ($fil ? 'Asahan ang mahina hanggang katamtamang ulan' : 'Expect light to medium rain')
                .($thunder ? ($fil ? ' at kulog' : ' and thunder') : '').$place.'.';
        }

        // Everyday weather, said the way people talk (2026-12-30: worded for older farmers).
        $good = preg_match('/\bfair\b/i', $t) ? ($fil ? 'Maganda ang panahon, pero ' : 'Good weather, but ') : '';
        if (! $rain && ! $thunder) {
            return match (true) {
                $good !== '' => ($fil ? 'Maganda ang panahon' : 'Good weather').$place.'.',
                (bool) preg_match('/partly cloudy/i', $t) => ($fil ? 'Magiging maulap kung minsan' : 'It will be cloudy at times').$place.'.',
                (bool) preg_match('/cloudy/i', $t) => ($fil ? 'Magiging maulap' : 'It will be cloudy').$place.'.',
                default => null,
            };
        }
        $scattered = (bool) preg_match('/scattered|widespread/i', $t);
        $isolated = (bool) preg_match('/isolated/i', $t);
        $light = preg_match('/light rain/i', $t) && ! preg_match('/shower/i', $t);
        $some = $fil ? ' sa ilang lugar' : ' in some places';
        $many = $fil ? ' sa maraming lugar' : ' in many places';
        $line = match (true) {
            $scattered && preg_match('/scattered[^.]*isolated thunder/i', $t) && ! preg_match('/scattered[^.]*and thunder/i', $t) => $fil ? 'uulan'.$many.' at maaaring kumulog'.$some : 'it will rain'.$many.' and may thunder'.$some,
            $scattered && $thunder => ($fil ? 'uulan at kukulog' : 'it will rain and thunder').$many,
            $scattered => ($fil ? 'uulan' : 'it will rain').$many,
            $isolated && $thunder => ($fil ? 'maaaring umulan o kumulog' : 'it may rain or thunder').$some,
            $isolated && $light => ($fil ? 'maaaring umulan nang mahina' : 'it may rain lightly').$some,
            $isolated => ($fil ? 'maaaring umulan' : 'it may rain').$some,
            $thunder => ($fil ? 'maaaring umulan at kumulog' : 'it may rain and thunder').$place,
            $light => ($fil ? 'maaaring umulan nang mahina' : 'it may rain lightly').$place,
            default => ($fil ? 'maaaring umulan' : 'it may rain').$place,
        };

        return ucfirst($good.$line).'.';
    }
}
