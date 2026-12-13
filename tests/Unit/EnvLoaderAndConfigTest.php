<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config\AppConfig;
use App\Config\EnvLoader;
use PHPUnit\Framework\TestCase;

final class EnvLoaderAndConfigTest extends TestCase
{
    /** @var string[] */
    private array $tempFiles = [];

    /** @var string[] */
    private array $touchedKeys = [
        'TEST_KEY_ONE',
        'TEST_QUOTED',
        'TEST_EXISTING',
        'USAJOBS_EMAIL',
        'USAJOBS_API_KEY',
        'DB_HOST',
        'DB_NAME',
        'DB_USER',
        'DB_PASSWORD',
        'LLM_API_URL',
        'RESULTS_PER_PAGE',
        'MAX_RESULTS_TO_DISPLAY',
    ];

    protected function setUp(): void
    {
        $this->clearTestEnvVars();
    }

    protected function tearDown(): void
    {
        $this->clearTestEnvVars();
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testEnvLoaderParsesValidEnvFile(): void
    {
        $path = $this->createTempEnvFile("TEST_KEY_ONE=hello_world\nTEST_QUOTED=\"quoted value\"\n");

        EnvLoader::load($path, overwrite: true);

        $this->assertSame('hello_world', getenv('TEST_KEY_ONE'));
        $this->assertSame('quoted value', getenv('TEST_QUOTED'));
    }

    public function testEnvLoaderIgnoresCommentsAndBlankLines(): void
    {
        $content = "# This is a comment\n\n   # Indented comment\nTEST_KEY_ONE=clean_value\nINVALID_LINE_WITHOUT_EQUALS\n";
        $path = $this->createTempEnvFile($content);

        EnvLoader::load($path, overwrite: true);

        $this->assertSame('clean_value', getenv('TEST_KEY_ONE'));
    }

    public function testEnvLoaderDoesNotOverwriteExistingEnvByDefault(): void
    {
        putenv('TEST_EXISTING=from_docker');
        $path = $this->createTempEnvFile("TEST_EXISTING=from_file\n");

        EnvLoader::load($path, overwrite: false);

        $this->assertSame('from_docker', getenv('TEST_EXISTING'));
    }

    public function testAppConfigLoadsValuesFromEnvironment(): void
    {
        putenv('USAJOBS_EMAIL=dev@example.com');
        putenv('USAJOBS_API_KEY=secret-test-key');
        putenv('DB_HOST=mysql_host');
        putenv('DB_NAME=matcher_db');
        putenv('DB_USER=matcher_user');
        putenv('DB_PASSWORD=matcher_pass');
        putenv('LLM_API_URL=http://llm:5000/embed');
        putenv('RESULTS_PER_PAGE=250');
        putenv('MAX_RESULTS_TO_DISPLAY=10');

        $config = AppConfig::fromEnvironment();

        $this->assertTrue($config->hasUsaJobsCredentials());
        $this->assertSame('dev@example.com', $config->usajobsEmail);
        $this->assertSame('secret-test-key', $config->usajobsApiKey);
        $this->assertSame('mysql:host=mysql_host;dbname=matcher_db;charset=utf8mb4', $config->getDsn());
        $this->assertSame(250, $config->resultsPerPage);
        $this->assertSame(10, $config->maxResultsToDisplay);
    }

    public function testAppConfigUsesDefaultsWhenOptionalVarsUnset(): void
    {
        $config = AppConfig::fromEnvironment();

        $this->assertFalse($config->hasUsaJobsCredentials());
        $this->assertSame('db', $config->dbHost);
        $this->assertSame('job_matcher', $config->dbName);
        $this->assertSame(500, $config->resultsPerPage);
        $this->assertSame(5, $config->maxResultsToDisplay);
    }

    private function createTempEnvFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'env_test_');
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function clearTestEnvVars(): void
    {
        foreach ($this->touchedKeys as $key) {
            putenv($key);
            unset($_ENV[$key]);
        }
    }
}
