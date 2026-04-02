-- ============================================
-- Time Tracking System - Database Schema
-- Student: NKEMOUO MBOUKEU LUCIEN
-- Assignment #43
-- Compatible with MariaDB / MySQL on Parrot OS
-- ============================================

CREATE DATABASE IF NOT EXISTS timetracker_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE timetracker_db;

-- Users Table
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin','user') DEFAULT 'user',
    avatar VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Projects Table
CREATE TABLE IF NOT EXISTS projects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT,
    color VARCHAR(7) DEFAULT '#6C63FF',
    status ENUM('active','paused','completed','archived') DEFAULT 'active',
    deadline DATE DEFAULT NULL,
    budget DECIMAL(10,2) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Time Logs Table
CREATE TABLE IF NOT EXISTS time_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    project_id INT NOT NULL,
    description VARCHAR(255),
    start_time DATETIME NOT NULL,
    end_time DATETIME DEFAULT NULL,
    duration_seconds INT DEFAULT 0,
    is_running TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
);

-- Reports / Notes Table
CREATE TABLE IF NOT EXISTS reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    project_id INT DEFAULT NULL,
    title VARCHAR(200) NOT NULL,
    content TEXT,
    report_date DATE NOT NULL,
    total_hours DECIMAL(6,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL
);

-- Insert demo admin user (password: Admin@1234)
INSERT INTO users (name, email, password, role) VALUES
('Lucien Nkemouo', 'lucien@timetracker.com', '$2y$12$YKpRz0V1bWn3QwZ9kLm4DuCVl8P7sXjE1HtNdGfOqIyBaMvWcnEY6', 'admin');
-- Note: The above hash is for demo only. Use the register page to create real accounts.
