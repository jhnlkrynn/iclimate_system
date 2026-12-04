<?php

namespace App\Support;

use App\Models\ClimateRecord;
use App\Models\RiceProduction;
use Illuminate\Validation\ValidationException;

/**
 * SQA 2026-12-04: one duplicate rule for climate and rice production records, the same columns as the tables' unique
 * indexes. Used by the Add / Edit forms (a second record used to end in a database error) and the CSV import.
 *  - climate records: one per date (climate_records_unique_date)
 *  - rice production: one per barangay, season, year and irrigation type (rice_productions_unique_record)
 */
final class RecordDuplicates
{
    public const KEYS = [
        'climate-records' => ['record_date'],
        'rice-productions' => ['barangay', 'season', 'year', 'irrigation_type'],
    ];

    public const MESSAGES = [
        'climate-records' => 'A climate record for this date already exists. Open that record to change it.',
        'rice-productions' => 'A rice production record for this barangay, season, year and irrigation type already exists. Open that record to change it.',
    ];

    /** The field the message is shown under on the form. */
    private const FIELD = ['climate-records' => 'record_date', 'rice-productions' => 'barangay'];

    /** Comparable key of a row (dates as Y-m-d, text in lower case, no irrigation type = ''). */
    public static function key(string $type, array $data): string
    {
        return mb_strtolower(implode('|', array_map(
            fn (string $column): string => match ($column) {
                'record_date' => date('Y-m-d', strtotime((string) $data[$column])),
                'year' => (string) (int) $data[$column],
                default => trim((string) ($data[$column] ?? '')),
            },
            self::KEYS[$type],
        )));
    }

    public static function exists(string $type, array $data, ?int $ignoreId = null): bool
    {
        $model = $type === 'climate-records' ? ClimateRecord::class : RiceProduction::class;
        $query = $model::query()->withoutGlobalScopes()->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId));

        foreach (self::KEYS[$type] as $column) {
            $value = $data[$column] ?? null;
            match (true) {
                $column === 'record_date' => $query->whereDate($column, date('Y-m-d', strtotime((string) $value))),
                $value === null || $value === '' => $query->where(fn ($q) => $q->whereNull($column)->orWhere($column, '')),
                default => $query->where($column, $value),
            };
        }

        return $query->exists();
    }

    /** Stop a form save with a clear message when the record already exists. */
    public static function refuse(string $type, array $data, ?int $ignoreId = null): void
    {
        if (self::exists($type, $data, $ignoreId)) {
            throw ValidationException::withMessages([self::FIELD[$type] => self::MESSAGES[$type]]);
        }
    }
}
