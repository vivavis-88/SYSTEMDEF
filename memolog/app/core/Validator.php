<?php

declare(strict_types=1);

class Validator
{
    public const PH_PHONE_REGEX = '/^\+639\d{9}$/';
    public const USERNAME_REGEX = '/^[A-Za-z0-9._\-]{3,30}$/';
    public const PERSON_NAME_REGEX = '/^[\p{L}\s.\'\-]{2,80}$/u';
    public const LICENSE_REGEX = '/^[A-Za-z0-9\-]{4,30}$/';
    public const SAFE_EMAIL_REGEX = '/^[A-Za-z0-9._%+\-]{1,64}@[A-Za-z0-9.\-]{1,253}\.[A-Za-z]{2,15}$/';
    public const STORE_CONTACT_REGEX = '/^[0-9+\-\s()]{7,30}$/';

    private array $errors = [];

    public static function hasControlChars(string $value): bool
    {
        return preg_match('/[\x00-\x1F\x7F]/', $value) === 1;
    }

    /**
     * Normalize legacy stored Philippine numbers (e.g. 09171234567) to +639171234567 for form display.
     */
    public static function formatPhPhone(?string $raw): string
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '' || strcasecmp($val, 'Not provided') === 0) {
            return '';
        }
        $compact = preg_replace('/[\s\-()]+/', '', $val) ?? $val;
        if (preg_match('/^\+639\d{9}$/', $compact)) {
            return $compact;
        }
        if (preg_match('/^09\d{9}$/', $compact)) {
            return '+63' . substr($compact, 1);
        }
        if (preg_match('/^639\d{9}$/', $compact)) {
            return '+' . $compact;
        }
        if (preg_match('/^9\d{9}$/', $compact)) {
            return '+63' . $compact;
        }
        return $val;
    }

    public function required(string $field, mixed $value, string $label): self
    {
        if (trim((string) $value) === '') {
            $this->errors[$field] = "{$label} is required.";
        }
        return $this;
    }

    public function email(string $field, string $value, string $label = 'Email'): self
    {
        return $this->safeEmail($field, $value, $label, 100);
    }

    public function safeEmail(string $field, string $value, string $label = 'Email', int $max = 100): self
    {
        if ($value === '') {
            return $this;
        }
        if (self::hasControlChars($value)) {
            $this->errors[$field] = "{$label} contains invalid characters.";
            return $this;
        }
        if (mb_strlen($value) > $max) {
            $this->errors[$field] = "{$label} must not exceed {$max} characters.";
            return $this;
        }
        if (!filter_var($value, FILTER_VALIDATE_EMAIL) || !preg_match(self::SAFE_EMAIL_REGEX, $value)) {
            $this->errors[$field] = "{$label} must be a valid email address (no spaces or special symbols).";
        }
        return $this;
    }

    public function phPhone(string $field, string $value, string $label = 'Contact Number'): self
    {
        if ($value === '') {
            return $this;
        }
        if (self::hasControlChars($value) || !preg_match(self::PH_PHONE_REGEX, $value)) {
            $this->errors[$field] = "{$label} must follow +639XXXXXXXXX format (13 characters max, starting with +639).";
        }
        return $this;
    }

    public function username(string $field, string $value, string $label = 'Username', int $min = 3, int $max = 30): self
    {
        if ($value === '') {
            return $this;
        }
        if (self::hasControlChars($value)) {
            $this->errors[$field] = "{$label} contains invalid characters.";
            return $this;
        }
        if (mb_strlen($value) < $min || mb_strlen($value) > $max) {
            $this->errors[$field] = "{$label} must be {$min}-{$max} characters.";
            return $this;
        }
        if (!preg_match('/^[A-Za-z0-9._\-]+$/', $value)) {
            $this->errors[$field] = "{$label} may only contain letters, numbers, dots, underscores, or hyphens.";
        }
        return $this;
    }

    public function personName(string $field, string $value, string $label = 'Full Name', int $min = 2, int $max = 80): self
    {
        if ($value === '') {
            return $this;
        }
        if (self::hasControlChars($value)) {
            $this->errors[$field] = "{$label} contains invalid characters.";
            return $this;
        }
        if (mb_strlen($value) < $min || mb_strlen($value) > $max) {
            $this->errors[$field] = "{$label} must be {$min}-{$max} characters.";
            return $this;
        }
        if (!preg_match(self::PERSON_NAME_REGEX, $value)) {
            $this->errors[$field] = "{$label} may only contain letters, spaces, periods, hyphens, or apostrophes.";
        }
        return $this;
    }

    public function licenseNo(string $field, string $value, string $label = 'License Number'): self
    {
        if ($value === '') {
            return $this;
        }
        if (self::hasControlChars($value) || !preg_match(self::LICENSE_REGEX, $value)) {
            $this->errors[$field] = "{$label} must be 4-30 letters, numbers, or hyphens.";
        }
        return $this;
    }

    public function passwordBounds(string $field, string $value, int $min = 6, int $max = 72, string $label = 'Password'): self
    {
        if ($value === '') {
            return $this;
        }
        if (str_contains($value, "\0")) {
            $this->errors[$field] = "{$label} contains invalid characters.";
            return $this;
        }
        $len = mb_strlen($value);
        if ($len < $min) {
            $this->errors[$field] = "{$label} must be at least {$min} characters.";
        } elseif ($len > $max) {
            $this->errors[$field] = "{$label} must not exceed {$max} characters.";
        }
        return $this;
    }

    public function maxLength(string $field, string $value, int $max, string $label): self
    {
        if ($value !== '' && mb_strlen($value) > $max) {
            $this->errors[$field] = "{$label} must not exceed {$max} characters.";
        }
        return $this;
    }

    public function noControlChars(string $field, string $value, string $label): self
    {
        if ($value !== '' && self::hasControlChars($value)) {
            $this->errors[$field] = "{$label} contains invalid control characters.";
        }
        return $this;
    }

    public function pattern(string $field, string $value, string $regex, string $message): self
    {
        if ($value !== '' && !preg_match($regex, $value)) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function positiveNumber(string $field, mixed $value, string $label): self
    {
        if ($value === '' || !is_numeric($value) || (float) $value < 0) {
            $this->errors[$field] = "{$label} must be a valid non-negative number.";
        }
        return $this;
    }

    public function minLength(string $field, string $value, int $min, string $label): self
    {
        if ($value !== '' && mb_strlen($value) < $min) {
            $this->errors[$field] = "{$label} must be at least {$min} characters.";
        }
        return $this;
    }

    public function addError(string $field, string $message): self
    {
        $this->errors[$field] = $message;
        return $this;
    }

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): string
    {
        return reset($this->errors) ?: '';
    }
}
