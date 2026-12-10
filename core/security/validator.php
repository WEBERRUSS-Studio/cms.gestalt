<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - validator
 *
 * Input validation utilities.
 */

class Validator
{
    protected array $data = [];
    protected array $rules = [];
    protected array $errors = [];
    protected array $messages = [];

    public function __construct(array $data = [], array $rules = [], array $messages = [])
    {
        $this->data = $data;
        $this->rules = $rules;
        $this->messages = $messages;
    }

    public static function make(array $data, array $rules, array $messages = []): self
    {
        return new self($data, $rules, $messages);
    }

    /**
     * Check if a value matches a regex pattern.
     *
     * @param string $value The value to check.
     * @param string $pattern The regex pattern (with delimiters).
     * @return bool True if the value matches the pattern.
     */
    public static function matches(string $value, string $pattern): bool
    {
        return @preg_match($pattern, $value) === 1;
    }

    public function setData(array $data): self
    {
        $this->data = $data;
        return $this;
    }

    public function setRules(array $rules): self
    {
        $this->rules = $rules;
        return $this;
    }

    public function getRules(): array
    {
        return $this->rules;
    }

    public function rule(string $field, string|array $rules): self
    {
        $this->rules[$field] = is_string($rules) ? $this->parseRules($rules) : $rules;
        return $this;
    }

    public function rules(string $field, string ...$rules): self
    {
        return $this->rule($field, $rules);
    }

    public function message(string $field, string $message): self
    {
        $this->messages[$field] = $message;
        return $this;
    }

    public function messages(array $messages): self
    {
        $this->messages = array_merge($this->messages, $messages);
        return $this;
    }

    protected function parseRules(string $rules): array
    {
        $result = [];
        foreach (explode('|', $rules) as $rule) {
            $result[] = trim($rule);
        }
        return $result;
    }

    public function validate(): bool
    {
        $this->errors = [];
        foreach ($this->rules as $field => $ruleList) {
            $value = $this->get($field);
            $rules = is_array($ruleList) ? $ruleList : $this->parseRules($ruleList);
            foreach ($rules as $rule) {
                $this->applyRule($field, $value, $rule);
            }
        }
        return empty($this->errors);
    }

    public function passes(): bool
    {
        return $this->validate();
    }

    public function fails(): bool
    {
        return !$this->validate();
    }

    protected function applyRule(string $field, mixed $value, string|array $rule): void
    {
        if (is_array($rule)) {
            $name = $rule[0] ?? '';
            $params = $rule[1] ?? [];
        } else {
            $colonPos = strpos($rule, ':');
            if ($colonPos !== false) {
                $name = substr($rule, 0, $colonPos);
                $params = explode(',', substr($rule, $colonPos + 1));
            } else {
                $name = $rule;
                $params = [];
            }
        }
        $method = 'validate' . ucfirst($name);
        if (method_exists($this, $method)) {
            $result = $this->$method($field, $value, $params);
            if ($result !== true) {
                // Use the returned error message if the validation method
                // provided one (already contains proper placeholders), 
                // otherwise fall back to generating the message.
                $this->errors[$field][] = is_string($result) ? $result : $this->getMessage($field, $name);
            }
        }
    }

    protected function validateRequired(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value) || $value === '' || (is_array($value) && empty($value))) {
            return $this->getMessage($field, 'required');
        }
        return true;
    }

    protected function validateEmail(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value) || $value === '') return true;
        if (!is_string($value)) return "The {$field} must be a string.";
        if (filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) return $this->getMessage($field, 'email');
        return true;
    }

    protected function validateUrl(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value) || $value === '') return true;
        if (!is_string($value)) return "The {$field} must be a string.";
        if (filter_var(trim($value), FILTER_VALIDATE_URL) === false) return $this->getMessage($field, 'url');
        return true;
    }

    protected function validateMin(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value)) return true;
        $min = isset($params[0]) ? (int)$params[0] : 0;
        if (is_array($value)) {
            return count($value) < $min ? $this->getMessage($field, 'min', ['min' => $min]) : true;
        }
        if (!is_numeric($value)) {
            return mb_strlen((string)$value) < $min ? $this->getMessage($field, 'min', ['min' => $min]) : true;
        }
        // Past the !is_numeric return above, $value is float|int|numeric-string —
        // the ternary's (int) branch was dead, the float cast covers all three.
        $num = (float)$value;
        return $num < $min ? $this->getMessage($field, 'min', ['min' => $min]) : true;
    }

    protected function validateMax(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value)) return true;
        $max = isset($params[0]) ? (int)$params[0] : PHP_INT_MAX;
        if (is_array($value)) {
            return count($value) > $max ? $this->getMessage($field, 'max', ['max' => $max]) : true;
        }
        if (!is_numeric($value)) {
            return mb_strlen((string)$value) > $max ? $this->getMessage($field, 'max', ['max' => $max]) : true;
        }
        // Past the !is_numeric return above, $value is float|int|numeric-string —
        // the ternary's (int) branch was dead, the float cast covers all three.
        $num = (float)$value;
        return $num > $max ? $this->getMessage($field, 'max', ['max' => $max]) : true;
    }

    protected function validateMinLength(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value) || $value === '') return true;
        $min = isset($params[0]) ? (int)$params[0] : 0;
        return mb_strlen((string)$value) < $min ? $this->getMessage($field, 'minLength', ['min' => $min]) : true;
    }

    protected function validateMaxLength(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value) || $value === '') return true;
        $max = isset($params[0]) ? (int)$params[0] : PHP_INT_MAX;
        return mb_strlen((string)$value) > $max ? $this->getMessage($field, 'maxLength', ['max' => $max]) : true;
    }

    protected function validateNumeric(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value) || $value === '') return true;
        return !is_numeric($value) ? $this->getMessage($field, 'numeric') : true;
    }

    protected function validateInteger(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value) || $value === '') return true;
        if (is_int($value)) return true;
        if (is_string($value) && preg_match('/^-?\d+$/', trim($value))) return true;
        return $this->getMessage($field, 'integer');
    }

    protected function validateBoolean(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value)) return true;
        $valid = [0, 1, '0', '1', true, false, 'true', 'false', 'yes', 'no', 'on', 'off'];
        return !in_array($value, $valid, true) ? $this->getMessage($field, 'boolean') : true;
    }

    protected function validateDate(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value) || $value === '') return true;
        if (!is_string($value)) return "The {$field} must be a string.";
        $format = $params[0] ?? 'Y-m-d';
        $dt = \DateTime::createFromFormat($format, trim($value));
        return ($dt === false || $dt->format($format) !== trim($value)) ? $this->getMessage($field, 'date') : true;
    }

    protected function validateIn(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value) || empty($params)) return true;
        $allowed = array_map(fn($p) => is_array($p) ? implode(',', $p) : $p, $params);
        return !in_array($value, $allowed, true) ? $this->getMessage($field, 'in', ['values' => implode(', ', $allowed)]) : true;
    }

    protected function validateRegex(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value) || $value === '') return true;
        if (empty($params)) return "The regex rule requires a pattern parameter.";
        $pattern = $params[0];
        if ($pattern[0] !== '/') $pattern = '/' . $pattern . '/';

        // Prevent ReDoS: reject patterns with nested quantifiers (e.g., (a+)+, (a*)*)
        // These patterns cause exponential backtracking on non-matching input.
        if (preg_match('/\([^()]*[+*][^()]*\)[+*]/', $pattern)) {
            return "The regex pattern for {$field} is too complex and may cause performance issues.";
        }

        // Limit pattern length to prevent DoS
        if (strlen($pattern) > 512) {
            return "The regex pattern for {$field} exceeds the maximum allowed length.";
        }

        $error = @preg_match($pattern, (string)$value);
        if ($error === false) {
            // Invalid regex — log and fail gracefully
            Log::warning('Invalid regex in validator', ['pattern' => $pattern, 'field' => $field]);
            return $this->getMessage($field, 'regex');
        }
        return $error !== 1 ? $this->getMessage($field, 'regex') : true;
    }

    protected function validateArray(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value)) return true;
        return !is_array($value) ? $this->getMessage($field, 'array') : true;
    }

    protected function validateJson(string $field, mixed $value, array $params): bool|string
    {
        if (is_null($value) || $value === '') return true;
        if (is_array($value)) return true;
        if (!is_string($value)) return "The {$field} must be a string or array.";
        json_decode($value, true);
        return json_last_error() !== JSON_ERROR_NONE ? $this->getMessage($field, 'json') : true;
    }

    public function first(string $field): ?string
    {
        return $this->errors[$field][0] ?? null;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function hasErrors(): bool
    {
        return !empty($this->errors);
    }

    protected function getMessage(string $field, string $rule, array $params = []): string
    {
        $key = "{$field}.{$rule}";
        if (isset($this->messages[$key])) return $this->replacePlaceholders($this->messages[$key], $field, $params);
        if (isset($this->messages[$rule])) return $this->replacePlaceholders($this->messages[$rule], $field, $params);
        $defaults = [
            'required'  => "The {$field} is required.",
            'email'     => "The {$field} must be a valid email address.",
            'url'       => "The {$field} must be a valid URL.",
            'min'       => "The {$field} must be at least {min}.",
            'max'       => "The {$field} must not exceed {max}.",
            'minLength' => "The {$field} must be at least {min} characters.",
            'maxLength' => "The {$field} must not exceed {max} characters.",
            'numeric'   => "The {$field} must be a numeric value.",
            'integer'   => "The {$field} must be an integer.",
            'boolean'   => "The {$field} must be true or false.",
            'date'      => "The {$field} must be a valid date.",
            'in'        => "The {$field} must be one of: {values}.",
            'regex'     => "The {$field} format is invalid.",
            'array'     => "The {$field} must be an array.",
            'json'      => "The {$field} must be valid JSON.",
        ];
        $message = $defaults[$rule] ?? "The {$field} validation failed.";
        return $this->replacePlaceholders($message, $field, $params);
    }

    protected function replacePlaceholders(string $message, string $field, array $params): string
    {
        $r = ['{field}' => $field];
        foreach ($params as $k => $v) {
            $r["{{{$k}}}"] = $v;
            $r["{{$k}}"] = $v;
        }
        return str_replace(array_keys($r), array_values($r), $message);
    }

    protected function get(string $key, mixed $default = null): mixed
    {
        $keys = explode('.', $key);
        $value = $this->data;
        foreach ($keys as $k) {
            if (is_array($value) && array_key_exists($k, $value)) {
                $value = $value[$k];
            } else {
                return $default;
            }
        }
        return $value;
    }

    public function hasFieldErrors(string $field): bool
    {
        return !empty($this->errors[$field]);
    }

    public function all(): array
    {
        $messages = [];
        foreach ($this->errors as $fieldErrors) {
            $messages = array_merge($messages, $fieldErrors);
        }
        return $messages;
    }

    public function toJsonResponse(): array
    {
        $errors = [];
        foreach ($this->errors as $field => $messages) {
            $errors[$field] = $messages[0] ?? '';
        }
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    public function validateOrExit(int $httpCode = 422): void
    {
        if ($this->validate()) return;
        http_response_code($httpCode);
        echo json_encode($this->toJsonResponse());
        exit;
    }
}
