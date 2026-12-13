<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Auth\AuthService;
use App\Config\AppConfig;
use App\Config\EnvLoader;
use App\Model\JobMatch;
use App\Repository\MySqlJobRepository;
use App\Repository\MySqlResumeRepository;
use App\Repository\MySqlUserRepository;
use App\Service\CosineSimilarityCalculator;
use App\Service\JobMatcherService;
use App\Service\LlmEmbeddingClient;
use App\Service\PdfResumeExtractor;
use App\Service\UsaJobsClient;

session_start();
ini_set('memory_limit', '1024M');

// Load .env for local non-Docker runs (Docker Compose injects env vars directly)
EnvLoader::load(dirname(__DIR__) . '/.env');
$config = AppConfig::fromEnvironment();

$error = '';
$success = '';

// Composition Root: wire concrete dependencies into high-level services
try {
    $pdo = new PDO($config->getDsn(), $config->dbUser, $config->dbPassword);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    http_response_code(500);
    die('Database connection failed. Please verify the MySQL container is running and .env settings are valid.');
}

$authService = new AuthService(new MySqlUserRepository($pdo));

$jobMatcherService = new JobMatcherService(
    resumeExtractor: new PdfResumeExtractor(),
    resumeRepository: new MySqlResumeRepository($pdo),
    jobSource: new UsaJobsClient(
        apiEmail: $config->usajobsEmail,
        apiKey: $config->usajobsApiKey,
        resultsPerPage: $config->resultsPerPage
    ),
    jobRepository: new MySqlJobRepository($pdo),
    embeddingService: new LlmEmbeddingClient($config->llmApiUrl),
    similarityCalculator: new CosineSimilarityCalculator(),
    maxResultsToDisplay: $config->maxResultsToDisplay
);

// Handle HTTP POST Requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = (string) $_POST['action'];

    if ($action === 'register') {
        $result = $authService->register(
            (string) ($_POST['username'] ?? ''),
            (string) ($_POST['password'] ?? '')
        );

        if ($result['success']) {
            $success = $result['message'];
        } else {
            $error = $result['message'];
        }
    }

    if ($action === 'login') {
        $userId = $authService->authenticate(
            (string) ($_POST['username'] ?? ''),
            (string) ($_POST['password'] ?? '')
        );

        if ($userId !== null) {
            $_SESSION['user_id'] = $userId;
            header('Location: index.php');
            exit;
        }

        $error = 'Invalid username or password.';
    }

    if ($action === 'upload' && isset($_SESSION['user_id'], $_FILES['resume'])) {
        try {
            $matches = $jobMatcherService->matchJobs(
                userId: (int) $_SESSION['user_id'],
                resumeFilePath: (string) $_FILES['resume']['tmp_name'],
                keyword: (string) ($_POST['keyword'] ?? ''),
                location: (string) ($_POST['location'] ?? '')
            );

            $_SESSION['top_jobs'] = array_map(
                static fn(JobMatch $match): array => $match->toArray(),
                $matches
            );

            header('Location: index.php');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Resume-to-Job Matcher</title>
    <style>
        body { font-family: sans-serif; max-width: 800px; margin: 2rem auto; line-height: 1.5; }
        .job-card { border: 1px solid #ccc; padding: 1rem; margin-bottom: 1rem; border-radius: 4px; }
        .error { color: #b00020; font-weight: bold; }
        .success { color: #1b5e20; font-weight: bold; }
        .form-section { border: 1px solid #ddd; padding: 1.5rem; margin-bottom: 1.5rem; border-radius: 8px; }
    </style>
</head>
<body>
    <h1>Resume-to-Job Matcher</h1>

    <?php if ($error !== ''): ?>
        <p class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
        <p class="success"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <?php if (!isset($_SESSION['user_id'])): ?>
        <div class="form-section">
            <h2>Login</h2>
            <form method="POST">
                <input type="hidden" name="action" value="login">
                <label for="login-username">Username:</label><br>
                <input id="login-username" type="text" name="username" required><br><br>
                <label for="login-password">Password:</label><br>
                <input id="login-password" type="password" name="password" required><br><br>
                <button type="submit">Login</button>
            </form>
        </div>

        <div class="form-section">
            <h2>Register</h2>
            <form method="POST">
                <input type="hidden" name="action" value="register">
                <label for="reg-username">Username:</label><br>
                <input id="reg-username" type="text" name="username" required><br><br>
                <label for="reg-password">Password (min 6 chars):</label><br>
                <input id="reg-password" type="password" name="password" minlength="6" required><br><br>
                <button type="submit">Register</button>
            </form>
        </div>
    <?php else: ?>
        <p>Logged in. <a href="logout.php">Log out</a>.</p>

        <div class="form-section">
            <h2>Search &amp; Match Jobs</h2>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload">

                <label for="keyword">Keyword (Optional):</label><br>
                <input id="keyword" type="text" name="keyword" placeholder="e.g. Technology, Accounting"><br><br>

                <label for="location">Location (Optional):</label><br>
                <input id="location" type="text" name="location" placeholder="e.g. Kansas City, MO"><br><br>

                <label for="resume">Upload PDF Resume:</label><br>
                <input id="resume" type="file" name="resume" accept="application/pdf" required><br><br>

                <button type="submit">Match Jobs</button>
            </form>
        </div>

        <?php if (isset($_SESSION['top_jobs'])): ?>
            <h2>Matches Found: <?= count($_SESSION['top_jobs']) ?></h2>
            <?php if (count($_SESSION['top_jobs']) === 0): ?>
                <p>No matching job postings were found for your search criteria.</p>
            <?php else: ?>
                <?php foreach ($_SESSION['top_jobs'] as $job): ?>
                    <div class="job-card">
                        <h3><?= htmlspecialchars($job['title'], ENT_QUOTES, 'UTF-8') ?> (<?= round($job['score'] * 100, 1) ?>% Match)</h3>
                        <p><strong>Organization:</strong> <?= htmlspecialchars($job['org'], ENT_QUOTES, 'UTF-8') ?></p>
                        <?php if (!empty($job['location'])): ?>
                            <p><strong>Location:</strong> <?= htmlspecialchars($job['location'], ENT_QUOTES, 'UTF-8') ?></p>
                        <?php endif; ?>
                        <a href="<?= htmlspecialchars($job['url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">View Posting</a>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php unset($_SESSION['top_jobs']); ?>
        <?php endif; ?>
    <?php endif; ?>
</body>
</html>
