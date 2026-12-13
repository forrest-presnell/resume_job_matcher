# Refactoring Report — CS325 Project 2

## 1. Overview of Project 1 Technical Debt

In Project 1B, the entire PHP backend lived inside a single procedural file (`src/index.php`, ~240 lines). While functional as a proof-of-concept prototype, it accumulated significant technical debt:

1. **Monolithic "God Script"**: `src/index.php` simultaneously handled hardcoded credentials, database initialization, user registration/login, PDF shell extraction (`pdftotext`), paginated cURL requests to USAJOBS, HTTP calls to the Flask LLM container, MySQL caching queries, cosine similarity math, result sorting, and HTML rendering.
2. **Hardcoded Secrets**: The USAJOBS API email and key were written directly into `src/index.php`, creating a severe risk of leaking credentials into Git history or Docker images.
3. **Impossible to Unit Test**: Because business logic called `new PDO(...)`, `curl_init(...)`, and `shell_exec("pdftotext ...")` inline inside `if ($_POST['action'] === 'upload')`, it was impossible to verify matching, caching, authentication, or ranking logic without a live MySQL database, live USAJOBS API key, and running PyTorch container.
4. **High Coupling**: Swapping USAJOBS for another job API, replacing `all-MiniLM-L6-v2` with OpenAI embeddings, or changing MySQL to PostgreSQL required editing core matching logic directly.

---

## 2. Chosen SOLID Principles

To pay down this technical debt, the codebase was refactored around **two core SOLID principles**:

1. **(S) Single Responsibility Principle (SRP)** — *A class should have only one reason to change.*
2. **(D) Dependency Inversion Principle (DIP)** — *High-level modules should not depend on low-level modules; both should depend on abstractions.*

*(As a natural byproduct of DIP, the architecture also satisfies the **Open/Closed Principle**: new job boards, embedding providers, or databases can be added by implementing an interface without modifying `JobMatcherService` or `AuthService`.)*

---

## 3. Principle 1: Single Responsibility Principle (SRP)

### Why It Was Chosen
In Project 1B, modifying how USAJOBS pagination works, changing password validation rules, adjusting cosine similarity edge cases, or tweaking HTML markup all forced edits to the exact same `src/index.php` file. A bug in one concern risked breaking unrelated features.

### How It Was Implemented
The monolithic `src/index.php` was decomposed into focused, single-purpose PSR-4 classes under `src/`, while `public/index.php` became a thin composition root and presentation layer:

| Responsibility | Refactored Class |
| --- | --- |
| Environment file loading & configuration | `App\Config\EnvLoader`, `App\Config\AppConfig` |
| Domain data representation | `App\Model\JobPosting`, `App\Model\JobMatch` |
| User registration & password verification | `App\Auth\AuthService` |
| MySQL persistence (users, resumes, jobs) | `MySqlUserRepository`, `MySqlResumeRepository`, `MySqlJobRepository` |
| PDF text extraction (`poppler-utils`) | `App\Service\PdfResumeExtractor` |
| USAJOBS paginated API retrieval | `App\Service\UsaJobsClient` |
| Flask `all-MiniLM-L6-v2` embedding calls | `App\Service\LlmEmbeddingClient` |
| Vector similarity calculation | `App\Service\CosineSimilarityCalculator` |
| End-to-end job matching orchestration | `App\Service\JobMatcherService` |

### Before & After Code Snippet (SRP)

**Before (`Project 1B — src/index.php`, hardcoded config + inline math + inline DB/API/HTML):**
```php
// Hardcoded secrets mixed directly into the request script
$USAJOBS_EMAIL = "your_email@example.com";
$USAJOBS_KEY = "YOUR_API_KEY_HERE";

// Inline procedural helper in the same file as HTML and SQL
function cosineSimilarity($vecA, $vecB) {
    $dotProduct = 0; $normA = 0; $normB = 0;
    for ($i = 0; $i < count($vecA); $i++) {
        $dotProduct += $vecA[$i] * $vecB[$i];
        $normA += pow($vecA[$i], 2);
        $normB += pow($vecB[$i], 2);
    }
    if ($normA * $normB == 0) return 0;
    return $dotProduct / (sqrt($normA) * sqrt($normB));
}

// Registration SQL and password hashing mixed directly into POST routing
if ($_POST['action'] === 'register') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        $error = "Username already exists.";
    } else {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, password_hash) VALUES (?, ?)");
        $stmt->execute([$username, $hashedPassword]);
        $success = "Registration successful. You can now log in.";
    }
}
```

**After (`Project 2 — src/Auth/AuthService.php` & `src/Config/AppConfig.php`):**
```php
// Dedicated configuration object backed by .env / environment variables
final class AppConfig
{
    public static function fromEnvironment(): self
    {
        return new self(
            usajobsEmail: self::getEnvString('USAJOBS_EMAIL', ''),
            usajobsApiKey: self::getEnvString('USAJOBS_API_KEY', ''),
            dbHost: self::getEnvString('DB_HOST', 'db'),
            dbName: self::getEnvString('DB_NAME', 'job_matcher'),
            dbUser: self::getEnvString('DB_USER', 'root'),
            dbPassword: self::getEnvString('DB_PASSWORD', 'root'),
            llmApiUrl: self::getEnvString('LLM_API_URL', 'http://llm:5000/embed')
        );
    }
}

// Dedicated authentication service with one clear responsibility
final class AuthService
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository
    ) {}

    public function register(string $username, string $password): array
    {
        $cleanUsername = trim($username);
        if ($cleanUsername === '') {
            return ['success' => false, 'message' => 'Username cannot be empty.'];
        }
        if (strlen($password) < 6) {
            return ['success' => false, 'message' => 'Password must be at least 6 characters long.'];
        }
        if ($this->userRepository->findByUsername($cleanUsername) !== null) {
            return ['success' => false, 'message' => 'Username already exists.'];
        }

        $userId = $this->userRepository->create($cleanUsername, password_hash($password, PASSWORD_DEFAULT));
        return ['success' => true, 'message' => 'Registration successful. You can now log in.', 'userId' => $userId];
    }
}
```

---

## 4. Principle 2: Dependency Inversion Principle (DIP)

### Why It Was Chosen
In Project 1B, the job matching workflow was hard-wired directly to concrete infrastructure: `PDO` (MySQL), `curl_init("https://data.usajobs.gov/...")`, `curl_init("http://llm:5000/embed")`, and `shell_exec("pdftotext ...")`. Because high-level matching logic depended directly on low-level I/O implementations, unit testing required live external services, and replacing any single integration required rewriting the matching algorithm.

### How It Was Implemented
Seven interfaces were created under `src/Contracts/`:
- `UserRepositoryInterface`
- `ResumeRepositoryInterface`
- `JobRepositoryInterface`
- `ResumeExtractorInterface`
- `JobSourceInterface`
- `EmbeddingServiceInterface`
- `SimilarityCalculatorInterface`

Both high-level services (`JobMatcherService` and `AuthService`) accept these interfaces via **constructor dependency injection**. Concrete adapters (`MySqlJobRepository`, `UsaJobsClient`, `LlmEmbeddingClient`, `PdfResumeExtractor`) implement those interfaces and are wired together only at the application's entry point (`public/index.php`).

Similarly, the Python embedding service (`llm_api.py`) was refactored to use a `create_app(embedding_model=None)` factory so the Flask route depends on any object implementing `.encode(texts)` rather than hard-binding to `SentenceTransformer` at import time.

### Before & After Code Snippet (DIP)

**Before (`Project 1B — src/index.php`, tightly coupled to shell_exec, PDO, and cURL):**
```php
// Tightly coupled directly to pdftotext, PDO, and the Flask HTTP endpoint
$resumeText = shell_exec("pdftotext -layout " . escapeshellarg($tmp_name) . " -");
if (!$resumeText) die("Failed to read PDF.");

$resumeHash = hash('sha256', $resumeText);
$stmt = $pdo->prepare("SELECT semantic_value FROM resumes WHERE text_hash = ?");
$stmt->execute([$resumeHash]);
$existing = $stmt->fetch();

if ($existing) {
    $resumeEmbedding = json_decode($existing['semantic_value'], true);
} else {
    $resumeEmbedding = getEmbedding($resumeText); // Hardcoded cURL call to http://llm:5000/embed
    $stmt = $pdo->prepare("INSERT INTO resumes (user_id, text_hash, semantic_value) VALUES (?, ?, ?)");
    $stmt->execute([$_SESSION['user_id'], $resumeHash, json_encode($resumeEmbedding)]);
}
```

**After (`Project 2 — src/Service/JobMatcherService.php`, depending strictly on abstractions):**
```php
final class JobMatcherService
{
    public function __construct(
        private readonly ResumeExtractorInterface $resumeExtractor,
        private readonly ResumeRepositoryInterface $resumeRepository,
        private readonly JobSourceInterface $jobSource,
        private readonly JobRepositoryInterface $jobRepository,
        private readonly EmbeddingServiceInterface $embeddingService,
        private readonly SimilarityCalculatorInterface $similarityCalculator,
        private readonly int $maxResultsToDisplay = 5
    ) {}

    public function matchJobs(int $userId, string $resumeFilePath, string $keyword = '', string $location = ''): array
    {
        $resumeText = trim($this->resumeExtractor->extractText($resumeFilePath));
        $resumeHash = hash('sha256', $resumeText);

        $resumeEmbedding = $this->resumeRepository->findEmbeddingByHash($resumeHash);
        if ($resumeEmbedding === null) {
            $resumeEmbedding = $this->embeddingService->embed($resumeText);
            $this->resumeRepository->save($userId, $resumeHash, $resumeEmbedding);
        }
        // ... fetch jobs via $this->jobSource, cache via $this->jobRepository, score via $this->similarityCalculator
    }
}
```

**Testing Payoff (`tests/Unit/JobMatcherServiceTest.php` — zero live API/DB calls):**
```php
$embeddingService = new MockEmbeddingService([$resumeText => [1.0, 0.0, 0.0]]);
$matcher = new JobMatcherService(
    new MockResumeExtractor($resumeText),
    new MockResumeRepository(),
    new MockJobSource([$job]),
    new MockJobRepository(),
    $embeddingService,
    new CosineSimilarityCalculator()
);

$matches = $matcher->matchJobs(1, '/fake/resume.pdf');
$this->assertCount(1, $matches);
```

---

## 5. Summary of Improvements

| Area | Project 1B | Project 2 (Refactored) |
| --- | --- | --- |
| Code Organization | 1 procedural file (`src/index.php`) | 16 modular PSR-4 classes + 7 interfaces |
| Secrets Management | Hardcoded API email/key in PHP | `.env` file excluded via `.gitignore` & `.dockerignore` |
| Automated Testing | 0 tests (untestable tight coupling) | 34 unit tests (29 PHPUnit + 5 Pytest) with full mocking |
| Docker Image Portability | Relied on local `./src` bind mount | Self-contained `Dockerfile` ready for Docker Hub pull |
| CI/CD Automation | None | GitHub Actions workflow running PHPUnit & Pytest on every push |
