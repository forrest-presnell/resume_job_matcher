<?php
session_start();

ini_set('memory_limit', '1024M');

// Configuration
$USAJOBS_EMAIL = "your_email@example.com";
$USAJOBS_KEY = "YOUR_API_KEY_HERE";
$RESULTS_PER_PAGE = 500; 
$MAX_RESULTS_TO_DISPLAY = 5; // Set to 0 to return all results, or a positive integer (e.g., 5) to limit

try {
    $pdo = new PDO('mysql:host=db;dbname=job_matcher', 'root', 'root');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed. Is the db container running?");
}

// Helper: Fetch Semantic Value from local Python Language Model
function getEmbedding($text) {
    $ch = curl_init('http://llm:5000/embed');
    $payload = json_encode(["texts" => [$text]]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    $response = curl_exec($ch);
    curl_close($ch);
    $data = json_decode($response, true);
    return $data['embeddings'][0] ?? null;
}

// Helper: Compare Semantic Values (Cosine Similarity)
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

$error = "";
$success = "";

// Routing Logic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    // 1A. User Registration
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

    // 1B. User Login
    if ($_POST['action'] === 'login') {
        $username = trim($_POST['username']);
        $password = $_POST['password'];
        
        $stmt = $pdo->prepare("SELECT id, password_hash FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password_hash'])) {
																							   
													  
														
				
            $_SESSION['user_id'] = $user['id'];
		 
            header("Location: index.php");
            exit;
        } else {
            $error = "Invalid username or password.";
        }
    }

    // 2. Upload Resume, Fetch Jobs, and Match
    if ($_POST['action'] === 'upload' && isset($_FILES['resume'])) {
        $tmp_name = $_FILES['resume']['tmp_name'];
        $keyword = urlencode(trim($_POST['keyword'] ?? ''));
        $location = urlencode(trim($_POST['location'] ?? ''));
        
        // Extract text from PDF using poppler-utils
        $resumeText = shell_exec("pdftotext -layout " . escapeshellarg($tmp_name) . " -");
        if (!$resumeText) die("Failed to read PDF.");
        
        $resumeHash = hash('sha256', $resumeText);
        
        // Check if we already evaluated this resume
        $stmt = $pdo->prepare("SELECT semantic_value FROM resumes WHERE text_hash = ?");
        $stmt->execute([$resumeHash]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            $resumeEmbedding = json_decode($existing['semantic_value'], true);
        } else {
            $resumeEmbedding = getEmbedding($resumeText);
            $stmt = $pdo->prepare("INSERT INTO resumes (user_id, text_hash, semantic_value) VALUES (?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $resumeHash, json_encode($resumeEmbedding)]);
        }

        // Fetch USAJOBS with Pagination
        $jobItems = [];
        $page = 1;
        
        do {
            $url = "https://data.usajobs.gov/api/search?Keyword={$keyword}&LocationName={$location}&ResultsPerPage={$RESULTS_PER_PAGE}&Page={$page}";
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Host: data.usajobs.gov",
                "User-Agent: " . $USAJOBS_EMAIL,
                "Authorization-Key: " . $USAJOBS_KEY
            ]);
            $jobsResponse = curl_exec($ch);
            curl_close($ch);
            
            $jobsData = json_decode($jobsResponse, true);
            $currentItems = $jobsData['SearchResult']['SearchResultItems'] ?? [];
            $jobItems = array_merge($jobItems, $currentItems);
            
            $page++;
        } while (count($currentItems) === $RESULTS_PER_PAGE);
        
        $scoredJobs = [];
        
        // Process and score jobs
        foreach ($jobItems as $item) {
            $desc = $item['MatchedObjectDescriptor'];
            $jobText = $desc['PositionTitle'] . " " . ($desc['UserArea']['Details']['JobSummary'] ?? '');
            $jobHash = hash('sha256', $jobText);
            
            // Partial Data Retention Logic
            $stmt = $pdo->prepare("SELECT semantic_value FROM job_postings WHERE hash = ?");
            $stmt->execute([$jobHash]);
            $savedJob = $stmt->fetch();
            
            if ($savedJob) {
                $jobEmbedding = json_decode($savedJob['semantic_value'], true);
            } else {
                $jobEmbedding = getEmbedding($jobText);
                $stmt = $pdo->prepare("INSERT INTO job_postings (hash, title, organization, location, url, semantic_value) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $jobHash, 
                    $desc['PositionTitle'], 
                    $desc['OrganizationName'], 
                    $desc['PositionLocationDisplay'], 
                    $desc['PositionURI'], 
                    json_encode($jobEmbedding)
                ]);
            }
            
            // Compare the Resume Semantic Value to Job Semantic Value
            $score = cosineSimilarity($resumeEmbedding, $jobEmbedding);
            $scoredJobs[] = [
                'title' => $desc['PositionTitle'],
                'org' => $desc['OrganizationName'],
                'url' => $desc['PositionURI'],
                'score' => $score
            ];
        }
        
        // Sort by highest similarity score
        usort($scoredJobs, fn($a, $b) => $b['score'] <=> $a['score']);
        
        // Apply limit based on configuration
        if ($MAX_RESULTS_TO_DISPLAY > 0) {
            $_SESSION['top_jobs'] = array_slice($scoredJobs, 0, $MAX_RESULTS_TO_DISPLAY);
        } else {
            $_SESSION['top_jobs'] = $scoredJobs;
        }
        
        header("Location: index.php");
        exit;
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Resume-to-Job Matcher</title>
    <style>
        body { font-family: sans-serif; max-width: 800px; margin: 2rem auto; }
        .job-card { border: 1px solid #ccc; padding: 1rem; margin-bottom: 1rem; border-radius: 4px; }
        .error { color: red; }
        .success { color: green; }
        .form-section { border: 1px solid #ddd; padding: 1.5rem; margin-bottom: 1.5rem; border-radius: 8px; }
    </style>
</head>
<body>
    <h1>Job Matcher</h1>
    
    <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <?php if ($success): ?><p class="success"><?= htmlspecialchars($success) ?></p><?php endif; ?>
    
    <?php if (!isset($_SESSION['user_id'])): ?>
        <div class="form-section">
            <h2>Login</h2>
            <form method="POST">
                <input type="hidden" name="action" value="login">
                <label>Username:</label><br>
                <input type="text" name="username" required><br><br>
                <label>Password:</label><br>
                <input type="password" name="password" required><br><br>
                <button type="submit">Login</button>
            </form>
        </div>

        <div class="form-section">
            <h2>Register</h2>
            <form method="POST">
                <input type="hidden" name="action" value="register">
                <label>Username:</label><br>
                <input type="text" name="username" required><br><br>
                <label>Password:</label><br>
                <input type="password" name="password" required><br><br>
                <button type="submit">Register</button>
            </form>
        </div>
    <?php else: ?>
        <p>Logged in. <a href="logout.php">Log out</a>.</p>
        
        <div class="form-section">
            <h2>Search & Match Jobs</h2>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload">
                
                <label>Keyword (Optional):</label><br>
                <input type="text" name="keyword" placeholder="e.g. Technology, Accounting"><br><br>
                
                <label>Location (Optional):</label><br>
                <input type="text" name="location" placeholder="e.g. Kansas City, MO"><br><br>
                
                <label>Upload PDF Resume:</label><br>
                <input type="file" name="resume" accept="application/pdf" required><br><br>
                
                <button type="submit">Match Jobs</button>
            </form>
        </div>

        <?php if (isset($_SESSION['top_jobs'])): ?>
            <h2>Matches Found: <?= count($_SESSION['top_jobs']) ?></h2>
            <?php foreach ($_SESSION['top_jobs'] as $job): ?>
                <div class="job-card">
                    <h3><?= htmlspecialchars($job['title']) ?> (<?= round($job['score'] * 100, 1) ?>% Match)</h3>
                    <p><strong>Organization:</strong> <?= htmlspecialchars($job['org']) ?></p>
                    <a href="<?= htmlspecialchars($job['url']) ?>" target="_blank">View Posting</a>
                </div>
            <?php endforeach; ?>
            <?php unset($_SESSION['top_jobs']); ?>
        <?php endif; ?>
        
    <?php endif; ?>
</body>
</html>
