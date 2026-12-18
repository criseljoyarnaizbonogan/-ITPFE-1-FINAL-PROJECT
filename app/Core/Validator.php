<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Server-side validation. Rules are pipe-separated strings:
 *   required|string|max:150|email|numeric|min:0|integer|date|in:a,b|time|phone|bool
 * Throws HttpException(422) with field => message on failure.
 */
final class Validator
{
    public static function validate(array $data, array $rules): array
    {
        $errors = [];
        $clean = [];
        foreach ($rules as $field => $ruleString) {
            $rulesList = explode('|', $ruleString);
            $value = $data[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            $label = ucfirst(str_replace('_', ' ', $field));
            $present = !($value === null || $value === '' || $value === []);

            if (!$present) {
                if (in_array('required', $rulesList, true)) {
                    $errors[$field] = "$label is required";
                } elseif (in_array('nullable', $rulesList, true) && array_key_exists($field, $data)) {
                    $clean[$field] = null;
                }
                continue;
            }

            foreach ($rulesList as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $error = match ($name) {
                    'string' => is_string($value) ? null : "$label must be text",
                    'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : "$label must be a valid email address",
                    'numeric' => is_numeric($value) ? null : "$label must be a number",
                    'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false ? null : "$label must be a whole number",
                    'min' => is_numeric($value) && (float) $value < (float) $arg ? "$label must be at least $arg" : null,
                    'gt' => is_numeric($value) && (float) $value <= (float) $arg ? "$label must be greater than $arg" : null,
                    'max' => is_numeric($value) && !in_array('string', $rulesList, true)
                        ? ((float) $value > (float) $arg ? "$label must not exceed $arg" : null)
                        : (mb_strlen((string) $value) > (int) $arg ? "$label must not exceed $arg characters" : null),
                    'minlen' => mb_strlen((string) $value) < (int) $arg ? "$label must be at least $arg characters" : null,
                    'date' => self::isDate((string) $value) ? null : "$label must be a valid date (YYYY-MM-DD)",
                    'datetime' => strtotime((string) $value) !== false ? null : "$label must be a valid date and time",
                    'time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $value) ? null : "$label must be a valid time (HH:MM)",
                    'in' => in_array((string) $value, explode(',', (string) $arg), true) ? null : "$label is not a valid option",
                    'phone' => preg_match('/^\+?[0-9\s\-()]{7,20}$/', (string) $value) ? null : "$label must be a valid phone number",
                    'bool' => in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false', 'on'], true) ? null : "$label must be true or false",
                    default => null,
                };
                if ($error) {
                    $errors[$field] = $error;
                    break;
                }
            }
            if (!isset($errors[$field])) {
                $clean[$field] = $value;
            }
        }
        if ($errors) {
            throw HttpException::validation($errors);
        }
        return $clean;
    }

    public static function isDate(string $value): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value;
    }

    public static function toBool(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'on'], true);
    }
}
