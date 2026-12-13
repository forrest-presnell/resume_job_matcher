CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL
);

CREATE TABLE IF NOT EXISTS resumes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    text_hash VARCHAR(64) UNIQUE,
    semantic_value JSON,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS job_postings (
    hash VARCHAR(64) PRIMARY KEY,
    title VARCHAR(255),
    organization VARCHAR(255),
    location VARCHAR(255),
    url VARCHAR(255),
    semantic_value JSON
);
