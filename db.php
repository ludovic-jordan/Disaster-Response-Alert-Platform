<?php
/* ============================================================
   FILE: includes/db.php
   PURPOSE: Database connection and table initialization
   This file handles the MySQL connection using PDO (PHP Data Objects).
   PDO is safer than mysqli because it uses prepared statements
   which protect against SQL injection attacks.
   ============================================================ */

/* --- Database credentials ---
   Change these values to match your MySQL server settings.
   In production, move these to a .env file outside the web root. */
define('DB_HOST', 'localhost');      // The MySQL server hostname
define('DB_NAME', 'disaster_db');   // The name of your database
define('DB_USER', 'root');          // MySQL username
define('DB_PASS', '123456');              // MySQL password (empty for localhost default)
define('DB_CHARSET', 'utf8mb4');    // Character set: utf8mb4 supports emojis & all Unicode

/* --- Build the DSN (Data Source Name) ---
   DSN is a string that tells PDO which driver to use and how to connect. */
$dsn = "mysql:host=" . DB_HOST . "; dbname=" . DB_NAME . "; charset=" . DB_CHARSET;

/* --- PDO options ---
   These options configure how PDO behaves when errors occur and
   how it fetches data from the database. */
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,  // Throw exceptions on errors
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,        // Return rows as associative arrays
    PDO::ATTR_EMULATE_PREPARES   => false,                   // Use real prepared statements
];

/* --- Try to create the PDO connection ---
   We wrap this in a try/catch so that if the connection fails,
   we display a friendly error message instead of crashing. */
try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options); // Create the PDO object (opens connection)
} catch (PDOException $e) {
    /* If the connection fails, stop execution and show the error.
       In production, you would log this error instead of displaying it. */
    die(json_encode(['error' => 'Database connection failed: ' . $e->getMessage()]));
}

/* ============================================================
   CREATE TABLES IF THEY DON'T EXIST
   We use "CREATE TABLE IF NOT EXISTS" so this runs safely every
   time the app loads — it only creates tables the first time.
   ============================================================ */

/* --- Table: alerts ---
   Stores every disaster alert that is sent by coordinators.
   Each alert has a severity level, location, type, and status. */
$pdo->exec("
    CREATE TABLE IF NOT EXISTS alerts (
        id          INT AUTO_INCREMENT PRIMARY KEY,  /* Unique ID for each alert, auto-increments */
        title       VARCHAR(255) NOT NULL,           /* Short title of the alert */
        description TEXT NOT NULL,                   /* Full description of the disaster/situation */
        type        ENUM(
                        'earthquake','flood','fire',
                        'hurricane','tsunami','landslide',
                        'chemical','other'
                    ) NOT NULL,                      /* Type of disaster — restricted to known values */
        severity    ENUM('low','medium','high','critical') NOT NULL, /* How dangerous the alert is */
        location    VARCHAR(255) NOT NULL,           /* City, region, or GPS description */
        latitude    DECIMAL(10,7) DEFAULT NULL,      /* GPS latitude for map display */
        longitude   DECIMAL(10,7) DEFAULT NULL,      /* GPS longitude for map display */
        status      ENUM('active','resolved','monitoring') DEFAULT 'active', /* Current alert status */
        created_by  VARCHAR(100) NOT NULL,           /* Name/username of who created the alert */
        created_at  DATETIME DEFAULT CURRENT_TIMESTAMP, /* Automatically set when record is created */
        updated_at  DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP /* Auto-updated */
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

/* --- Table: responders ---
   Stores emergency responder teams that can be deployed to incidents.
   Each responder has a type, current status, and assigned alert. */
$pdo->exec("
    CREATE TABLE IF NOT EXISTS responders (
        id           INT AUTO_INCREMENT PRIMARY KEY, /* Unique ID for each responder record */
        name         VARCHAR(150) NOT NULL,          /* Name of the responder team or individual */
        type         ENUM(
                         'medical','fire','police',
                         'rescue','military','ngo','volunteer'
                     ) NOT NULL,                     /* Type of emergency responder */
        location     VARCHAR(255) NOT NULL,          /* Where the responder is currently based */
        status       ENUM('available','deployed','standby','offline') DEFAULT 'available', /* Current status */
        alert_id     INT DEFAULT NULL,               /* Foreign key: which alert they are assigned to */
        contact      VARCHAR(100) DEFAULT NULL,      /* Phone number or radio channel */
        created_at   DATETIME DEFAULT CURRENT_TIMESTAMP, /* When this responder was registered */
        FOREIGN KEY (alert_id) REFERENCES alerts(id) ON DELETE SET NULL /* If alert deleted, unassign */
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

/* --- Table: updates ---
   Stores real-time situation updates for each alert.
   Think of these as "timeline posts" attached to an alert. */
$pdo->exec("
    CREATE TABLE IF NOT EXISTS updates (
        id         INT AUTO_INCREMENT PRIMARY KEY, /* Unique ID for each update */
        alert_id   INT NOT NULL,                   /* Which alert this update belongs to */
        message    TEXT NOT NULL,                  /* The update message/content */
        author     VARCHAR(100) NOT NULL,          /* Who posted this update */
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP, /* When the update was posted */
        FOREIGN KEY (alert_id) REFERENCES alerts(id) ON DELETE CASCADE /* Delete updates if alert deleted */
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

/* --- Table: resources ---
   Tracks supplies and equipment available for disaster response.
   Examples: ambulances, tents, water supplies, food packs, etc. */
$pdo->exec("
    CREATE TABLE IF NOT EXISTS resources (
        id          INT AUTO_INCREMENT PRIMARY KEY, /* Unique ID */
        name        VARCHAR(150) NOT NULL,          /* Name of the resource (e.g., 'Field Ambulance') */
        category    ENUM(
                        'medical','food','shelter',
                        'transport','communication','rescue_equipment','other'
                    ) NOT NULL,                     /* Category of resource */
        quantity    INT NOT NULL DEFAULT 0,         /* How many units are available */
        location    VARCHAR(255) NOT NULL,          /* Where the resource is stored or deployed */
        alert_id    INT DEFAULT NULL,               /* If assigned to an alert, the alert's ID */
        status      ENUM('available','in_use','depleted') DEFAULT 'available', /* Current status */
        created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (alert_id) REFERENCES alerts(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

/* --- Insert sample data only if tables are empty ---
   This seeds the database with demo data so the app looks populated
   on first run. We check count before inserting to avoid duplicates. */
$alertCount = $pdo->query("SELECT COUNT(*) FROM alerts")->fetchColumn();
if ($alertCount == 0) {
    /* Insert 3 sample alerts with different severity levels */
    $pdo->exec("
        INSERT INTO alerts (title, description, type, severity, location, latitude, longitude, status, created_by) VALUES
        ('Major Flood Warning - Riverside District',
         'Flash flooding reported along the Riverside District following 48 hours of heavy rainfall. Multiple roads submerged. Evacuation underway for zones A and B.',
         'flood', 'critical', 'Riverside District, Metro City', 40.7128, -74.0060, 'active', 'Admin'),

        ('Wildfire Spreading - North Hills',
         'Wildfire detected in North Hills area. Fire has spread across 200 hectares. Wind conditions worsening. Residents in a 5km radius advised to evacuate.',
         'fire', 'high', 'North Hills, Eastside County', 34.0522, -118.2437, 'active', 'Coordinator Jane'),

        ('Earthquake Aftershocks - Downtown',
         'Magnitude 4.2 aftershock recorded following yesterdays 6.1 earthquake. Structural damage assessments ongoing. Emergency shelters operational at City Hall.',
         'earthquake', 'medium', 'Downtown Central', 37.7749, -122.4194, 'monitoring', 'Admin')
    ");

    /* Insert sample responders */
    $pdo->exec("
        INSERT INTO responders (name, type, location, status, alert_id, contact) VALUES
        ('Alpha Medical Team',    'medical',  'City Hospital Base',        'deployed',  1, '+1-555-0101'),
        ('Bravo Fire Unit',       'fire',     'Fire Station 7',            'deployed',  2, '+1-555-0202'),
        ('Charlie Rescue Squad',  'rescue',   'Emergency Operations Base', 'available', NULL, '+1-555-0303'),
        ('Delta Police Unit',     'police',   'Central Police Station',    'deployed',  1, '+1-555-0404'),
        ('NGO Relief Team',       'ngo',      'Community Center',          'standby',   NULL, '+1-555-0505')
    ");

    /* Insert sample resource entries */
    $pdo->exec("
        INSERT INTO resources (name, category, quantity, location, alert_id, status) VALUES
        ('Field Ambulances',   'medical',   5,  'City Hospital',          1, 'in_use'),
        ('Emergency Food Packs','food',    500,  'Warehouse District',     1, 'in_use'),
        ('Relief Tents',       'shelter',  120,  'Central Depot',          NULL, 'available'),
        ('Rescue Boats',       'transport', 8,   'Harbor Station',         1, 'in_use'),
        ('Satellite Phones',   'communication', 15, 'EOC Headquarters',   NULL, 'available'),
        ('Water Purifiers',    'medical',   20,  'Supply Depot B',         NULL, 'available')
    ");

    /* Insert sample timeline updates for alert #1 */
    $pdo->exec("
        INSERT INTO updates (alert_id, message, author) VALUES
        (1, 'Flood levels rising rapidly in Zone A. Evacuation buses dispatched.', 'Admin'),
        (1, 'Alpha Medical Team on site. 45 civilians evacuated so far.', 'Coordinator Jane'),
        (1, 'Bridge on Route 7 confirmed impassable. Alternate routes in effect.', 'Field Officer Lee'),
        (2, 'Fire perimeter established on eastern edge. Western spread ongoing.', 'Coordinator Jane'),
        (2, 'Aerial water drops scheduled for 14:00 local time.', 'Admin'),
        (3, 'Structural engineers assessing 12 buildings in the red zone.', 'Admin')
    ");
}
/* --- End of db.php ---
   $pdo is now available to any file that includes this file.
   All tables exist and sample data is loaded. */
?>
