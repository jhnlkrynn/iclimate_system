<?php

namespace App\Support;

use App\Models\Notification;
use App\Models\User;

/**
 * TC-LOC-001 (2026-12-07): a notification the system wrote (farm review, advisory alert, missing information, association
 * answer, account recovery, association report reminders) is shown in the reader's language, whatever language it was
 * saved in. The text is saved once, in the farmer's language at that moment; when the farmer later switches language,
 * it is matched against the known wording in both languages and rewritten with the same names, dates and reasons. Text
 * someone typed (an MAO announcement, an MAO reply) is never changed.
 */
final class NotificationWords
{
    /** @var list<array{en: string, fil: string}>|null */
    private static ?array $pairs = null;

    /** The wording pairs: placeholders (:name) stand for the parts that are kept as they are. */
    private static function pairs(): array
    {
        if (self::$pairs !== null) {
            return self::$pairs;
        }
        $pairs = [
            // FarmVerificationNotifier (written in the farmer's language at the time).
            ['en' => 'Farm sent for MAO review', 'fil' => 'Ipinadala para sa pagsusuri ng MAO'],
            ['en' => 'Your farm ":name" was sent for MAO review.', 'fil' => 'Ang iyong bukid na ":name" ay ipinadala para sa pagsusuri ng MAO (Pending).'],
            ['en' => 'Farm approved', 'fil' => 'Aprubado na ang iyong bukid'],
            ['en' => 'The MAO approved your farm ":name". It is now active on your dashboard.', 'fil' => 'Inaprubahan ng MAO ang iyong bukid na ":name". Aktibo na ito sa iyong dashboard.'],
            ['en' => 'Farm needs updates', 'fil' => 'Hindi naaprubahan ang iyong bukid'],
            ['en' => 'Your farm ":name" was rejected. Reason: :reason. Fix and resubmit: :url', 'fil' => 'Hindi naaprubahan ang iyong bukid na ":name". Dahilan: :reason. Ayusin at ipasa muli: :url'],
            // PlantingAdvisoryController::respondToFeedback (English only until now; the message is the MAO's own words).
            ['en' => 'MAO responded to your advisory feedback', 'fil' => 'Sumagot ang MAO sa iyong puna sa payo'],
            // AccountRecovery.
            ['en' => 'Account recovery code issued', 'fil' => 'May ibinigay na code para sa pagbawi ng account'],
            ['en' => 'MAO staff member :staff gave out a code to set a new password for your account on :when. If you did not ask for this, tell the Municipal Agriculture Office right away.',
                'fil' => 'Nagbigay si :staff ng MAO ng code para makapagtakda ng bagong password ang iyong account noong :when. Kung hindi mo ito hiniling, sabihan agad ang Municipal Agriculture Office.'],
            // Association report reminders (to association chairs).
            ['en' => 'Rice-yield report reminder', 'fil' => 'Paalala sa ulat ng ani ng palay'],
            ['en' => 'Overdue rice-yield report', 'fil' => 'Lampas na sa takdang araw ang ulat ng ani ng palay'],
            ['en' => 'Rice-yield report update', 'fil' => 'Balita tungkol sa ulat ng ani ng palay'],
            ['en' => 'Your association has not submitted its required report for :period.', 'fil' => 'Hindi pa naipapasa ng inyong samahan ang kinakailangang ulat para sa :period.'],
            ['en' => 'Please complete the required report for :period.', 'fil' => 'Pakikumpleto ang kinakailangang ulat para sa :period.'],
        ];
        // Wording kept in the lang files (AdvisoryPublishedNotifier, FarmerMissingInfoNotifier, FarmAssociations).
        $keys = ['farmer.advisories_page.alert_title', 'farmer.advisories_page.alert_title_lian', 'farmer.advisories_page.alert_message'];
        foreach (array_keys((array) trans('farmer.missing_info', [], 'en')) as $item) {
            if (is_array(trans('farmer.missing_info.'.$item, [], 'en'))) {
                $keys[] = 'farmer.missing_info.'.$item.'.title';
                $keys[] = 'farmer.missing_info.'.$item.'.message';
            }
        }
        foreach (['linked', 'created', 'rejected'] as $decision) {
            $keys[] = 'farms.association.notify.'.$decision.'.title';
            $keys[] = 'farms.association.notify.'.$decision.'.message';
        }
        foreach ($keys as $key) {
            $en = trans($key, [], 'en');
            $fil = trans($key, [], 'fil');
            if (is_string($en) && is_string($fil) && $en !== $key && $fil !== $key && $en !== $fil) {
                $pairs[] = ['en' => $en, 'fil' => $fil];
            }
        }

        return self::$pairs = $pairs;
    }

    /** The template as a pattern: placeholders match any text, everything else must be the same. */
    private static function pattern(string $template): string
    {
        $parts = preg_split('/(:[a-z_]+)/', $template, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $regex = '';
        foreach ($parts as $part) {
            $regex .= preg_match('/^:[a-z_]+$/', $part) ? '(?<'.substr($part, 1).'>.+?)' : preg_quote($part, '/');
        }

        return '/^'.$regex.'$/su';
    }

    /** The same system notification in $locale ('en' or 'fil'); any other text is returned as it is. */
    public static function forReader(?string $text, string $locale): ?string
    {
        if ($text === null || $text === '' || ! in_array($locale, ['en', 'fil'], true)) {
            return $text;
        }
        foreach (self::pairs() as $pair) {
            foreach (['en', 'fil'] as $from) {
                if ($from === $locale || preg_match(self::pattern($pair[$from]), $text, $match) !== 1) {
                    continue;
                }
                $out = $pair[$locale];
                foreach ($match as $name => $value) {
                    if (is_string($name)) {
                        $out = str_replace(':'.$name, $value, $out);
                    }
                }

                return $out;
            }
        }

        return $text;
    }

    /** The reader's language: a farmer's chosen language; staff read the text as it was written. */
    public static function localeFor(?User $reader, ?\Illuminate\Http\Request $request = null): ?string
    {
        if ($reader === null || $reader->role !== User::ROLE_FARMER) {
            return null;
        }

        return $request !== null ? FarmerLanguage::resolve($request) : (FarmerLanguage::isSupported($reader->getAttribute('preferred_language')) ? $reader->getAttribute('preferred_language') : FarmerLanguage::DEFAULT);
    }

    /** Title and message of a notification for its reader (unchanged for staff). */
    public static function translate(Notification $note, ?string $locale): Notification
    {
        if ($locale === null) {
            return $note;
        }
        $note->setAttribute('title', self::forReader($note->title, $locale));
        $note->setAttribute('message', self::forReader($note->message, $locale));
        $note->syncOriginalAttributes(['title', 'message']);   // shown only, never saved

        return $note;
    }
}
