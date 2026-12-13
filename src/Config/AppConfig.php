<?php

declare(strict_types=1);

namespace App\Config;

/**
 * Immutable configuration container populated from environment variables.
 */
final class AppConfig
{
    public function __construct(
        public readonly string $usajobsEmail,
        public readonly string $usajobsApiKey,
        public readonly string $dbHost,
        public readonly string $dbName,
        public readonly string $dbUser,
        public readonly string $dbPassword,
        public readonly string $llmApiUrl,
        public readonly int $resultsPerPage = 500,
        public readonly int $maxResultsToDisplay = 5
    ) {
    }

    public static function fromEnvironment(): self
    {
        return new self(
            usajobsEmail: self::getEnvString('USAJOBS_EMAIL', ''),
            usajobsApiKey: self::getEnvString('USAJOBS_API_KEY', ''),
            dbHost: self::getEnvString('DB_HOST', 'db'),
            dbName: self::getEnvString('DB_NAME', 'job_matcher'),
            dbUser: self::getEnvString('DB_USER', 'root'),
            dbPassword: self::getEnvString('DB_PASSWORD', 'root'),
            llmApiUrl: self::getEnvString('LLM_API_URL', 'http://llm:5000/embed'),
            resultsPerPage: (int) self::getEnvString('RESULTS_PER_PAGE', '500'),
            maxResultsToDisplay: (int) self::getEnvString('MAX_RESULTS_TO_DISPLAY', '5')
        );
    }

    public function getDsn(): string
    {
        return sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $this->dbHost, $this->dbName);
    }

    public function hasUsaJobsCredentials(): bool
    {
        return $this->usajobsEmail !== '' && $this->usajobsApiKey !== '';
    }

    private static function getEnvString(string $key, string $default): string
    {
        $value = getenv($key);
        if ($value === false || $value === '') {
            return $default;
        }

        return (string) $value;
    }
}
