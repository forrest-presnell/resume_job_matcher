# Resume-to-Job Matcher

A containerized, object-oriented web application that matches uploaded PDF resumes against live federal job postings from the USAJOBS API using local semantic embeddings (`all-MiniLM-L6-v2`) and cosine similarity.

Designed around **SOLID principles** (Single Responsibility & Dependency Inversion), the project features environment-based configuration (`.env`), an automated unit test suite with mocked external dependencies (**34 total tests** across PHPUnit and Pytest), UML architecture diagrams, Docker Compose orchestration, and a GitHub Actions CI pipeline.

---

## Architecture Overview

The system runs as three Docker containers orchestrated with Docker Compose:

1. **Web Application (`Dockerfile` — PHP 8.2 + Apache + `poppler-utils`)**: Serves `public/index.php`, handles authentication (`AuthService`), orchestrates matching (`JobMatcherService`), extracts PDF text (`PdfResumeExtractor`), queries USAJOBS (`UsaJobsClient`), and computes cosine similarity (`CosineSimilarityCalculator`).
2. **Embedding Microservice (`Dockerfile.llm` — Python 3.10 + Flask + `sentence-transformers`)**: Exposes `/embed` and `/health` using the local `all-MiniLM-L6-v2` model to generate 384-dimensional dense semantic vectors.
3. **Database (`mysql:8.0`)**: Persists user accounts (`users`) and implements partial data retention caching for resume and job semantic vectors (`resumes`, `job_postings`) keyed by SHA-256 content hashes.

### Documentation & Diagrams

* **UML Class Diagram:** `docs/uml_class_diagram.mmd` (and exported image `docs/uml_class_diagram.png`)
* **UML Sequence Diagram:** `docs/uml_sequence_diagram.mmd` (and exported image `docs/uml_sequence_diagram.png`)
* **SOLID Refactoring Report:** [`REFACTORING.md`](REFACTORING.md)

---

## Prerequisites

* **Docker** and **Docker Compose** (for containerized execution)
* **USAJOBS Developer API Key** (free at https://developer.usajobs.gov/)
* *(Optional, for running tests outside Docker)* **PHP 8.2+**, **Composer 2+**, and **Python 3.10+**

---

## Environment Setup

API credentials and database configuration are never hardcoded in source files or committed to Git.

1. Clone the repository:

   ```bash
   git clone <[YOUR_REPOSITORY_URL](https://github.com/forrest-presnell/resume_job_matcher)>
   cd resume-job-matcher
   ```

2. Create your local `.env` file from the provided template:

   ```bash
   cp .env.example .env
   ```

3. Edit `.env` and insert your USAJOBS developer credentials:

   ```env
   USAJOBS_EMAIL=your_email@example.com
   USAJOBS_API_KEY=your_api_key_here
   RESULTS_PER_PAGE=500
   MAX_RESULTS_TO_DISPLAY=5
   DB_HOST=db
   DB_NAME=job_matcher
   DB_USER=root
   DB_PASSWORD=root
   LLM_API_URL=http://llm:5000/embed
   ```

> **Security Note:** `.env` is listed in both `.gitignore` and `.dockerignore` so secrets are never committed to GitHub or baked into Docker images.

---

## Installing Dependencies (Local Development)

### PHP Dependencies (PSR-4 Autoloader & PHPUnit)

```bash
composer install
```

### Python Dependencies (Flask Microservice & Pytest)

```bash
pip install -r requirements.txt
```

---

## Running the Application with Docker

### Option A: Build and Run Locally

```bash
docker compose up --build -d
```

* Open your browser to **http://localhost:8080**
* Register an account, log in, enter optional keyword/location filters, and upload a PDF resume.
* Stop the containers when finished:

  ```bash
  docker compose down
  ```

### Option B: Run Using Pre-Built Docker Hub Images

If you prefer to pull pre-built images from Docker Hub instead of building locally, ensure your `.env` file is configured and run:

```bash
docker compose -f docker-compose.hub.yml pull
docker compose -f docker-compose.hub.yml up -d
```

* Open your browser to **http://localhost:8080**
* Stop the containers when finished:

  ```bash
  docker compose -f docker-compose.hub.yml down
  ```

---

## Running the Test Suite

The test suite contains **34 automated unit tests** (**29 PHPUnit tests** + **5 Pytest tests**). All external dependencies (MySQL, USAJOBS API, `pdftotext`, and `all-MiniLM-L6-v2`) are replaced with mock interfaces so tests execute in seconds without network calls or live containers.

### Run PHPUnit Tests (29 tests)

```bash
composer install
vendor/bin/phpunit --testdox
```

### Run Python Microservice Tests (5 tests)

```bash
pip install flask pytest
pytest -v tests/python/
```

### Run PHPUnit Inside Docker (No Local PHP Required)

```bash
docker run --rm -v "$(pwd)":/app -w /app composer:2 install --no-interaction
docker run --rm -v "$(pwd)":/app -w /app php:8.2-cli vendor/bin/phpunit --testdox
```

---

## Continuous Integration (GitHub Actions)

Every push and pull request automatically triggers `.github/workflows/ci.yml`, which runs two parallel jobs:

* **`php-tests`**: Validates `composer.json`, lints every PHP file (`php -l`), and runs all 29 PHPUnit unit tests.
* **`python-tests`**: Installs `flask` and `pytest` and executes all 5 mocked Flask microservice tests.

---

## Project Structure

```text
├── .github/workflows/ci.yml       # GitHub Actions CI pipeline
├── docs/                          # Mermaid UML Class & Sequence Diagrams
├── public/                        # Apache DocumentRoot (index.php, logout.php)
├── src/
│   ├── Auth/                      # AuthService
│   ├── Config/                    # EnvLoader, AppConfig
│   ├── Contracts/                 # 7 SOLID/DIP PHP interfaces
│   ├── Model/                     # JobPosting, JobMatch value objects
│   ├── Repository/                # MySQL PDO repository implementations
│   └── Service/                   # JobMatcherService, UsaJobsClient, LlmEmbeddingClient, etc.
├── tests/
│   ├── Mocks/                     # Mock classes for DB, LLM, PDF, and USAJOBS
│   ├── Unit/                      # 29 PHPUnit unit test cases
│   └── python/                    # 5 Pytest test cases for llm_api.py
├── Dockerfile                     # Self-contained PHP 8.2-Apache web image
├── Dockerfile.llm                 # Python 3.10 Flask + sentence-transformers image
├── docker-compose.yml             # Local build-and-run orchestration
├── docker-compose.hub.yml         # Docker Hub pull-and-run orchestration
├── init.sql                       # MySQL database schema
├── llm_api.py                     # Flask embedding microservice
├── composer.json                  # PHP dependencies & PSR-4 autoloading
├── phpunit.xml                    # PHPUnit configuration
├── requirements.txt               # Python dependencies
├── .env.example                   # Environment variable template
├── README.md                      # Setup, run, Docker, and test instructions
└── REFACTORING.md                 # SOLID principles refactoring report
```
