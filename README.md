# ChronoTrack — Time Tracking System
### Assignment #43 | Student: NKEMOUO MBOUKEU LUCIEN

---

## 📁 Project Structure

```
timetracker/
├── index.php              → Redirects to login or dashboard
├── login.php              → Login page
├── register.php           → Registration page
├── logout.php             → Logout handler
├── dashboard.php          → Main dashboard with stats
├── projects.php           → Projects management (CRUD)
├── timer.php              → Live timer + manual entries
├── logs.php               → All time logs with search/filter
├── reports.php            → Analytics & saved reports
├── profile.php            → Profile settings + password change
├── database.sql           → Database schema
├── includes/
│   ├── config.php         → DB config, helpers, session
│   ├── header.php         → Sidebar + topbar layout
│   └── footer.php         → Closing tags + JS
└── assets/
    └── css/
        └── style.css      → Full responsive stylesheet
```

---

## 🚀 Installation on Parrot OS (Apache + MariaDB)

### Step 1 — Create Database

```bash
sudo mysql -u root -p
```

Inside MariaDB shell:
```sql
CREATE DATABASE timetracker_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'tracker_user'@'localhost' IDENTIFIED BY 'YourSecurePassword123!';
GRANT ALL PRIVILEGES ON timetracker_db.* TO 'tracker_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

### Step 2 — Configure the App

Edit `/var/www/html/timetracker/includes/config.php`:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');       // Your DB user
define('DB_PASS', ''); // Your DB password
define('DB_NAME', 'timetracker_db');
define('APP_URL', 'http://localhost:0000');
```

### Step 3 — Enable Apache mod_rewrite (optional)

```bash
sudo a2enmod rewrite
sudo systemctl restart apache2
```

### Step 4 — Access the App

Open your browser and go to:
```
http://localhost:0000
```

---

## 🔐 First Login

1. Go to `http://localhost:0000/register.php`
2. Create your admin account
3. Log in and start tracking!



# timetracking
