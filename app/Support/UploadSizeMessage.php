<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/**
 * Size errors for uploads that PHP stopped before the app's own rules could run.
 *
 * A file over upload_max_filesize arrives as an invalid UploadedFile, and Laravel then reports only
 * "The :attribute failed to upload." This turns that into the field's own size message, using the
 * form's max: rule (in kilobytes) or, without one, the server's limit.
 */
final class UploadSizeMessage
{
    /** Feed and message attachments: up to 50 MB each (the max: rule of CommunityFeedController / MessagingController). */
    public const ATTACHMENT_MAX_KB = 51200;

    /** TC-FED-005 (2026-12-07): the one plain message for an attachment over the limit, wherever it is caught. */
    public static function attachmentMessage(): string
    {
        return __('File is larger than :size. Choose a smaller file and try again.', ['size' => self::humanSize(self::ATTACHMENT_MAX_KB)]);
    }

    /** True for the feed's attachments.N and a message's attachment field. */
    public static function isAttachment(string $attribute): bool
    {
        return preg_match('/^attachments?(\.\d+)?$/', $attribute) === 1;
    }

    /** Message for the validator's "uploaded" failure on $attribute. */
    public static function forFailedUpload(string $message, string $attribute, Validator $validator): string
    {
        $file = Arr::get($validator->getData(), $attribute);
        if (! $file instanceof UploadedFile || ! in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return $message;
        }

        if (self::isAttachment($attribute)) {
            return self::attachmentMessage();
        }

        $kilobytes = self::ruleMaxKilobytes($validator, $attribute) ?? (int) floor(self::serverLimitBytes() / 1024);

        return __('The :attribute must not be greater than :size.', [
            'attribute' => $validator->getDisplayableAttribute($attribute),
            'size' => self::humanSize($kilobytes),
        ]);
    }

    /** The smaller of PHP's upload and post limits, in bytes. */
    public static function serverLimitBytes(): int
    {
        $limits = array_filter([
            self::iniBytes((string) ini_get('upload_max_filesize')),
            self::iniBytes((string) ini_get('post_max_size')),
        ], static fn (int $bytes): bool => $bytes > 0);

        return $limits === [] ? 0 : min($limits);
    }

    /** "2 MB", "50 MB", "500 KB". */
    public static function humanSize(int $kilobytes): string
    {
        if ($kilobytes >= 1024 && $kilobytes % 1024 === 0) {
            return ($kilobytes / 1024).' MB';
        }

        return $kilobytes >= 1024 ? round($kilobytes / 1024, 1).' MB' : $kilobytes.' KB';
    }

    public static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private static function ruleMaxKilobytes(Validator $validator, string $attribute): ?int
    {
        foreach ((array) ($validator->getRules()[$attribute] ?? []) as $rule) {
            if (is_string($rule) && preg_match('/^max:(\d+)$/', $rule, $match) === 1) {
                return (int) $match[1];
            }
        }

        return null;
    }
}
