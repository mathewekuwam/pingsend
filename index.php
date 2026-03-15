<?php
session_start();

$host = '127.0.0.1';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO("mysql:host=$host", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Create DB if not exists
    $pdo->exec("CREATE DATABASE IF NOT EXISTS pingsend CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE pingsend");
    
    // Create tables
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        first_name VARCHAR(100) NOT NULL,
        last_name VARCHAR(100) NOT NULL,
        email VARCHAR(255) UNIQUE NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        business_name VARCHAR(255),
        sms_volume VARCHAR(100),
        use_case VARCHAR(100),
        credits INT DEFAULT 10000,
        sms_provider VARCHAR(100) DEFAULT 'Twilio',
        api_key VARCHAR(255) DEFAULT 'sk_live_XXXXXXXXXXXXXXXXXXXX',
        sender_id VARCHAR(100) DEFAULT 'PingSend',
        opt_out_stop TINYINT(1) DEFAULT 1,
        opt_out_footer VARCHAR(255) DEFAULT 'Reply STOP to unsubscribe',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // Ensure columns exist for existing users
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS sms_provider VARCHAR(100) DEFAULT 'Twilio'");
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS api_key VARCHAR(255) DEFAULT 'sk_live_XXXXXXXXXXXXXXXXXXXX'");
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS sender_id VARCHAR(100) DEFAULT 'PingSend'");
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS opt_out_stop TINYINT(1) DEFAULT 1");
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS opt_out_footer VARCHAR(255) DEFAULT 'Reply STOP to unsubscribe'");

    $pdo->exec("CREATE TABLE IF NOT EXISTS contacts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        name VARCHAR(255) NOT NULL,
        phone VARCHAR(50) NOT NULL,
        group_name VARCHAR(100) NOT NULL,
        status VARCHAR(50) DEFAULT 'Active',
        tags_json TEXT,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS campaigns (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        name VARCHAR(255) NOT NULL,
        group_name VARCHAR(100) NOT NULL,
        sent_count INT DEFAULT 0,
        delivered_count INT DEFAULT 0,
        failed_count INT DEFAULT 0,
        status VARCHAR(50) DEFAULT 'Draft',
        scheduled_date VARCHAR(50) DEFAULT '—',
        template_identifier VARCHAR(100) DEFAULT 'draft',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS templates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        name VARCHAR(255) NOT NULL,
        body TEXT NOT NULL,
        category VARCHAR(100) NOT NULL,
        use_count INT DEFAULT 0,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        text TEXT NOT NULL,
        time_str VARCHAR(50) NOT NULL,
        is_read TINYINT(1) DEFAULT 0,
        icon VARCHAR(50) DEFAULT 'info',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

} catch (PDOException $e) {
    die(json_encode(['error' => 'Database connection failed: ' . $e->getMessage()]));
}

function jsonResponse($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

$basePath = '/PingSend/';
$requestPath = str_replace($basePath, '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$requestPath = trim($requestPath, '/');

// Redirect root to dashboard/auth
if ($requestPath === '' && !isset($_GET['api'])) {
    if (isset($_SESSION['user_id'])) {
        header('Location: ' . $basePath . 'dashboard');
    } else {
        header('Location: ' . $basePath . 'auth');
    }
    exit;
}

// Serve HTML for extension-less routes
if (!isset($_GET['api'])) {
    if ($requestPath === 'auth') {
        readfile('auth.html');
        exit;
    }
    if ($requestPath === 'dashboard') {
        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . $basePath . 'auth');
            exit;
        }
        readfile('dashboard.html');
        exit;
    }
}

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

if (isset($_GET['api'])) {
    $api = $_GET['api'];
    
    // Register
    if ($api === 'register' && $method === 'POST') {
        $first_name = trim($input['first_name'] ?? '');
        $last_name = trim($input['last_name'] ?? '');
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';
        $business_name = trim($input['business_name'] ?? '');
        $sms_volume = trim($input['sms_volume'] ?? '');
        $use_case = trim($input['use_case'] ?? '');

        if (!$first_name || !$last_name || !$email || strlen($password) < 6) {
            jsonResponse(['error' => 'Invalid input data'], 400);
        }

        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            jsonResponse(['error' => 'Email already registered'], 400);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (first_name, last_name, email, password_hash, business_name, sms_volume, use_case) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($stmt->execute([$first_name, $last_name, $email, $hash, $business_name, $sms_volume, $use_case])) {
            $user_id = $pdo->lastInsertId();
            $_SESSION['user_id'] = $user_id;

            // Seed default templates
            $tStmt = $pdo->prepare("INSERT INTO templates (user_id, name, body, category, use_count) VALUES (?, ?, ?, ?, ?)");
            $tStmt->execute([$user_id, 'Flash Sale Promo', "🔥 Hi {name}, don't miss our flash sale! Get 30% off today only. Shop: {link} Reply STOP to opt out.", 'Marketing', 14]);
            $tStmt->execute([$user_id, 'OTP Verification', "Your PingSend verification code is {otp}. Valid for 10 minutes. Do NOT share this code.", 'Transactional', 842]);
            $tStmt->execute([$user_id, 'Appointment Remind', "Hi {name}, reminder: your appointment is on {date} at {time}. Reply C to confirm or R to reschedule.", 'Reminder', 37]);

            // Seed some contacts
            $cStmt = $pdo->prepare("INSERT INTO contacts (user_id, name, phone, group_name, status, tags_json) VALUES (?, ?, ?, ?, ?, ?)");
            $cStmt->execute([$user_id, 'Mathew Ekuwam', '+254 700 000 001', 'VIP Clients', 'Active', json_encode(['VIP', 'Nairobi'])]);
            $cStmt->execute([$user_id, 'Sofia Chen', '+254 711 000 002', 'Newsletter', 'Active', json_encode(['Newsletter'])]);
            $cStmt->execute([$user_id, 'Lena Müller', '+49 30 000 0004', 'EU Partners', 'Active', json_encode(['EU', 'Partner'])]);

            // Seed some notifications
            $nStmt = $pdo->prepare("INSERT INTO notifications (user_id, text, time_str, is_read, icon) VALUES (?, ?, ?, ?, ?)");
            $nStmt->execute([$user_id, "Welcome to PingSend!", "Just now", 0, "✅"]);
            $nStmt->execute([$user_id, "Your 10,000 trial credits are active.", "1m ago", 0, "⚡"]);

            jsonResponse(['success' => true]);
        } else {
            jsonResponse(['error' => 'Registration failed'], 500);
        }
    }

    // Login
    if ($api === 'login' && $method === 'POST') {
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';

        $stmt = $pdo->prepare("SELECT id, password_hash FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id'] = $user['id'];
            jsonResponse(['success' => true]);
        } else {
            jsonResponse(['error' => 'Invalid email or password'], 401);
        }
    }

    // Logout
    if ($api === 'logout') {
        session_destroy();
        jsonResponse(['success' => true]);
    }

    // Forgot Password
    if ($api === 'forgot-password' && $method === 'POST') {
        jsonResponse(['success' => true]);
    }

    // Dashboard Data
    if ($api === 'dashboard' && $method === 'GET') {
        if (!isset($_SESSION['user_id'])) {
            jsonResponse(['error' => 'Unauthorized'], 401);
        }
        $user_id = $_SESSION['user_id'];

        // Get user info
        $uStmt = $pdo->prepare("SELECT first_name, last_name, email, credits, business_name, sms_provider, api_key, sender_id, opt_out_stop, opt_out_footer FROM users WHERE id = ?");
        $uStmt->execute([$user_id]);
        $user = $uStmt->fetch(PDO::FETCH_ASSOC);
        if ($user) {
            $user['opt_out_stop'] = (bool)$user['opt_out_stop'];
        }

        // Get contacts
        $cStmt = $pdo->prepare("SELECT id, name, phone, group_name as `group`, status, tags_json as tags FROM contacts WHERE user_id = ?");
        $cStmt->execute([$user_id]);
        $contactsRaw = $cStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($contactsRaw as &$c) {
            $c['tags'] = json_decode($c['tags'], true) ?: [];
        }

        // Get campaigns
        $campStmt = $pdo->prepare("SELECT id, name, group_name as `group`, sent_count as sent, delivered_count as delivered, failed_count as failed, status, scheduled_date as date, template_identifier as template FROM campaigns WHERE user_id = ? ORDER BY id DESC LIMIT 10");
        $campStmt->execute([$user_id]);
        $campaignsRaw = $campStmt->fetchAll(PDO::FETCH_ASSOC);

        // Get templates
        $tStmt = $pdo->prepare("SELECT id, name, body, category, use_count as uses FROM templates WHERE user_id = ?");
        $tStmt->execute([$user_id]);
        $templatesRaw = $tStmt->fetchAll(PDO::FETCH_ASSOC);

        // Get notifications
        $nStmt = $pdo->prepare("SELECT id, text, time_str as time, is_read as `read`, icon FROM notifications WHERE user_id = ? ORDER BY id DESC");
        $nStmt->execute([$user_id]);
        $notifsRaw = $nStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($notifsRaw as &$n) {
            $n['read'] = (bool)$n['read'];
        }

        jsonResponse([
            'user' => $user,
            'contacts' => $contactsRaw,
            'campaigns' => $campaignsRaw,
            'templates' => $templatesRaw,
            'notifications' => $notifsRaw
        ]);
    }

    // Create Campaign
    if ($api === 'campaigns' && $method === 'POST') {
        if (!isset($_SESSION['user_id'])) {
            jsonResponse(['error' => 'Unauthorized'], 401);
        }
        $user_id = $_SESSION['user_id'];

        $name = trim($input['name'] ?? '');
        $group = trim($input['group'] ?? 'All Contacts');
        $msg = trim($input['msg'] ?? '');
        $is_draft = !empty($input['is_draft']);

        if (!$name) {
            jsonResponse(['error' => 'Campaign name is required'], 400);
        }

        if ($is_draft) {
            $stmt = $pdo->prepare("INSERT INTO campaigns (user_id, name, group_name, status) VALUES (?, ?, ?, 'Draft')");
            $stmt->execute([$user_id, $name, $group]);
            jsonResponse(['success' => true]);
        } else {
            if (!$msg) {
                jsonResponse(['error' => 'Message cannot be empty'], 400);
            }

            // Deduct credits
            $cStmt = $pdo->prepare("SELECT COUNT(*) FROM contacts WHERE user_id = ?" . ($group !== 'All Contacts' ? " AND group_name = ?" : ""));
            if ($group !== 'All Contacts') {
                $cStmt->execute([$user_id, $group]);
            } else {
                $cStmt->execute([$user_id]);
            }
            $recipient_count = $cStmt->fetchColumn();

            // Quick fallback, if no contacts, sending is invalid, but handle edge case
            if ($recipient_count === 0) {
               jsonResponse(['error' => 'No contacts to send to'], 400);
            }

            $uStmt = $pdo->prepare("SELECT credits FROM users WHERE id = ?");
            $uStmt->execute([$user_id]);
            $credits = $uStmt->fetchColumn();

            if ($recipient_count > $credits) {
                jsonResponse(['error' => 'Insufficient credits'], 400);
            }

            $pdo->prepare("UPDATE users SET credits = credits - ? WHERE id = ?")->execute([$recipient_count, $user_id]);

            // Save campaign
            $stmt = $pdo->prepare("INSERT INTO campaigns (user_id, name, group_name, sent_count, delivered_count, status, scheduled_date) VALUES (?, ?, ?, ?, ?, 'Completed', DATE_FORMAT(NOW(), '%b %e, %Y'))");
            $stmt->execute([$user_id, $name, $group, $recipient_count, $recipient_count]);
            
            jsonResponse(['success' => true]);
        }
    }

    // Templates CRUD
    if ($api === 'templates') {
        if (!isset($_SESSION['user_id'])) {
            jsonResponse(['error' => 'Unauthorized'], 401);
        }
        $user_id = $_SESSION['user_id'];

        if ($method === 'POST') {
            $name = trim($input['name'] ?? '');
            $body = trim($input['body'] ?? '');
            $category = trim($input['category'] ?? 'Default');
            if (!$name || !$body) jsonResponse(['error' => 'Name and body required'], 400);

            $stmt = $pdo->prepare("INSERT INTO templates (user_id, name, body, category) VALUES (?, ?, ?, ?)");
            $stmt->execute([$user_id, $name, $body, $category]);
            jsonResponse(['success' => true, 'id' => $pdo->lastInsertId()]);
        } elseif ($method === 'PUT') {
            $id = $input['id'] ?? 0;
            $name = trim($input['name'] ?? '');
            $body = trim($input['body'] ?? '');
            $category = trim($input['category'] ?? '');
            if (!$id || !$name || !$body) jsonResponse(['error' => 'Invalid data'], 400);

            $stmt = $pdo->prepare("UPDATE templates SET name=?, body=?, category=? WHERE id=? AND user_id=?");
            $stmt->execute([$name, $body, $category, $id, $user_id]);
            jsonResponse(['success' => true]);
        } elseif ($method === 'DELETE') {
            $id = $_GET['id'] ?? ($input['id'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM templates WHERE id=? AND user_id=?");
            $stmt->execute([$id, $user_id]);
            jsonResponse(['success' => true]);
        }
    }

    // Settings API
    if ($api === 'settings' && $method === 'PUT') {
        if (!isset($_SESSION['user_id'])) {
            jsonResponse(['error' => 'Unauthorized'], 401);
        }
        $user_id = $_SESSION['user_id'];

        $biz = trim($input['business_name'] ?? '');
        $email = trim($input['email'] ?? '');
        $provider = trim($input['sms_provider'] ?? '');
        $apiKey = trim($input['api_key'] ?? '');
        $senderId = trim($input['sender_id'] ?? '');
        $optOutStop = !empty($input['opt_out_stop']) ? 1 : 0;
        $optOutFooter = trim($input['opt_out_footer'] ?? '');

        $stmt = $pdo->prepare("UPDATE users SET business_name=?, email=?, sms_provider=?, api_key=?, sender_id=?, opt_out_stop=?, opt_out_footer=? WHERE id=?");
        if ($stmt->execute([$biz, $email, $provider, $apiKey, $senderId, $optOutStop, $optOutFooter, $user_id])) {
            jsonResponse(['success' => true]);
        } else {
            jsonResponse(['error' => 'Failed to update settings'], 500);
        }
    }

    // Contacts CRUD
    if ($api === 'contacts') {
        if (!isset($_SESSION['user_id'])) {
            jsonResponse(['error' => 'Unauthorized'], 401);
        }
        $user_id = $_SESSION['user_id'];

        if ($method === 'POST') {
            // Check if it's an import or single
            if (isset($input['import']) && is_array($input['contacts'])) {
                $inserted = 0;
                $stmt = $pdo->prepare("INSERT INTO contacts (user_id, name, phone, group_name, status, tags_json) VALUES (?, ?, ?, ?, 'Active', ?)");
                foreach ($input['contacts'] as $c) {
                    $cName = trim($c['name'] ?? '');
                    $cPhone = trim($c['phone'] ?? '');
                    $cGroup = trim($c['group'] ?? 'Imported');
                    $cTags  = $c['tags'] ?? [];
                    if (!is_array($cTags) && is_string($cTags)) {
                        $cTags = array_map('trim', explode(',', $cTags));
                    }
                    $tagsJson = json_encode(array_values(array_unique(array_filter($cTags))));

                    if ($cName && $cPhone) {
                        try {
                            $stmt->execute([$user_id, $cName, $cPhone, $cGroup, $tagsJson]);
                            $inserted++;
                        } catch(Exception $e) {}
                    }
                }
                jsonResponse(['success' => true, 'inserted' => $inserted]);
            } else {
                // Add single
                $name = trim($input['name'] ?? '');
                $phone = trim($input['phone'] ?? '');
                $group = trim($input['group'] ?? 'Default');
                
                if (!$name || !$phone) {
                    jsonResponse(['error' => 'Name and phone are required'], 400);
                }

                $tags = $input['tags'] ?? [];
                if (!is_array($tags) && is_string($tags)) {
                    $tags = array_map('trim', explode(',', $tags));
                }
                $tagsJson = json_encode(array_values(array_unique(array_filter($tags))));

                $stmt = $pdo->prepare("INSERT INTO contacts (user_id, name, phone, group_name, status, tags_json) VALUES (?, ?, ?, ?, 'Active', ?)");
                if ($stmt->execute([$user_id, $name, $phone, $group, $tagsJson])) {
                    jsonResponse(['success' => true, 'id' => $pdo->lastInsertId()]);
                } else {
                    jsonResponse(['error' => 'Failed to add contact'], 500);
                }
            }
        } elseif ($method === 'PUT') {
            // Edit
            $id = $input['id'] ?? 0;
            $name = trim($input['name'] ?? '');
            $phone = trim($input['phone'] ?? '');
            $group = trim($input['group'] ?? '');
            $status = trim($input['status'] ?? '');

            if (!$id || !$name || !$phone) {
                jsonResponse(['error' => 'Invalid data'], 400);
            }

            $tags = $input['tags'] ?? [];
            if (!is_array($tags) && is_string($tags)) {
                $tags = array_map('trim', explode(',', $tags));
            }
            $tagsJson = json_encode(array_values(array_unique(array_filter($tags))));

            $stmt = $pdo->prepare("UPDATE contacts SET name=?, phone=?, group_name=?, status=?, tags_json=? WHERE id=? AND user_id=?");
            if ($stmt->execute([$name, $phone, $group, $status, $tagsJson, $id, $user_id])) {
                jsonResponse(['success' => true]);
            } else {
                jsonResponse(['error' => 'Failed to update'], 500);
            }
        } elseif ($method === 'DELETE') {
            // Delete
            $id = $_GET['id'] ?? ($input['id'] ?? 0);
            if (!$id) {
                jsonResponse(['error' => 'ID required'], 400);
            }
            $stmt = $pdo->prepare("DELETE FROM contacts WHERE id=? AND user_id=?");
            $stmt->execute([$id, $user_id]);
            jsonResponse(['success' => true]);
        }
    }

    jsonResponse(['error' => 'Not Found'], 404);
}

// Fallback if not API and not matched route
if (!isset($_GET['api'])) {
    jsonResponse(['error' => 'Route not found'], 404);
}
