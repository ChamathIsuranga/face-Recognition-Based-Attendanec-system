<?php
// Enable detailed error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Database configuration
$host = "bqjisp36l0vtxkxbx7nv-mysql.services.clever-cloud.com";
$user = "ujuamu9ia5ldivw2";
$password = "fw4dNNOBlHBUEbuvGYru"; // set your MySQL password if any
$dbname = "bqjisp36l0vtxkxbx7nv";
$port = 3306;    // Default MySQL port (TiDB usually uses 4000)

// Create connection
$conn = @mysqli_connect($host, $user, $password, $dbname, $port);

// Check connection
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}


// Notification Helpers
if (!function_exists('add_notification')) {
    function add_notification($conn, $user_id, $title, $message, $link = null) {
        $user_id = intval($user_id);
        $title = mysqli_real_escape_string($conn, $title);
        $message = mysqli_real_escape_string($conn, $message);
        $link_val = $link ? "'" . mysqli_real_escape_string($conn, $link) . "'" : "NULL";
        $sql = "INSERT INTO notifications (user_id, title, message, link, is_read, created_at) 
                VALUES ($user_id, '$title', '$message', $link_val, 0, NOW())";
        return mysqli_query($conn, $sql);
    }
}

if (!function_exists('notify_role')) {
    function notify_role($conn, $role, $title, $message, $link = null) {
        $role = mysqli_real_escape_string($conn, $role);
        $res = mysqli_query($conn, "SELECT id FROM users WHERE role='$role'");
        $success = true;
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                if (!add_notification($conn, $row['id'], $title, $message, $link)) {
                    $success = false;
                }
            }
        }
        return $success;
    }
}

if (!function_exists('render_notifications_dropdown')) {
    function render_notifications_dropdown($conn, $user_id, $relative_path_prefix = '') {
        $user_id = intval($user_id);
        
        $query = mysqli_query($conn, "
            SELECT * FROM notifications 
            WHERE user_id='$user_id' 
            ORDER BY created_at DESC 
            LIMIT 5
        ");
        
        $count_query = mysqli_query($conn, "
            SELECT COUNT(*) as unread_count 
            FROM notifications 
            WHERE user_id='$user_id' AND is_read=0
        ");
        $count_data = mysqli_fetch_assoc($count_query);
        $unread_count = $count_data['unread_count'] ?? 0;
        
        $notifications = [];
        if ($query) {
            while ($row = mysqli_fetch_assoc($query)) {
                $notifications[] = $row;
            }
        }
        ?>
        <div class="dropdown me-3 position-relative" id="notificationsDropdownWrapper">
            <button class="btn btn-link position-relative p-0 text-decoration-none dropdown-toggle no-caret" type="button" id="bellDropdown" data-bs-toggle="dropdown" aria-expanded="false" style="color: inherit;">
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" class="bi bi-bell-fill" viewBox="0 0 16 16" style="transition: transform 0.2s ease;">
                    <path d="M8 16a2 2 0 0 0 2-2H6a2 2 0 0 0 2 2m.995-14.901a1 1 0 1 0-1.99 0A5 5 0 0 0 3 6c0 1.098-.5 6-2 7h14c-1.5-1-2-5.902-2-7 0-2.42-1.72-4.44-4.005-4.901"/>
                </svg>
                <?php if ($unread_count > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger border border-light" style="font-size: 0.65rem; padding: 0.25em 0.5em;">
                        <?php echo $unread_count; ?>
                    </span>
                <?php endif; ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 mt-2 py-0" aria-labelledby="bellDropdown" style="width: 320px; border-radius: 12px; font-size: 0.9rem; z-index: 9999;">
                <li class="p-3 border-bottom d-flex justify-content-between align-items-center bg-light" style="border-top-left-radius: 12px; border-top-right-radius: 12px;">
                    <span class="fw-bold text-dark">Notifications</span>
                    <?php if ($unread_count > 0): ?>
                        <a href="<?php echo $relative_path_prefix; ?>mark_read.php?mark_all=1" class="text-primary small text-decoration-none fw-semibold">Mark all as read</a>
                    <?php endif; ?>
                </li>
                <div style="max-height: 280px; overflow-y: auto;">
                    <?php if (count($notifications) > 0): ?>
                        <?php foreach ($notifications as $n): ?>
                            <li class="<?php echo $n['is_read'] ? '' : 'bg-unread'; ?>">
                                <a class="dropdown-item p-3 border-bottom d-flex flex-column align-items-start whitespace-normal" href="<?php echo $relative_path_prefix; ?>mark_read.php?id=<?php echo $n['id']; ?>" style="white-space: normal;">
                                    <div class="d-flex w-100 justify-content-between">
                                        <span class="fw-semibold text-dark <?php echo $n['is_read'] ? '' : 'fw-bold'; ?>"><?php echo htmlspecialchars($n['title']); ?></span>
                                        <small class="text-muted" style="font-size: 0.75rem;"><?php echo date('M d, H:i', strtotime($n['created_at'])); ?></small>
                                    </div>
                                    <p class="mb-0 mt-1 text-secondary small text-wrap"><?php echo htmlspecialchars($n['message']); ?></p>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li class="p-4 text-center text-muted">
                            <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" fill="currentColor" class="bi bi-bell-slash mb-2" viewBox="0 0 16 16">
                                <path d="M5.164 14H15c-1.5-1-2-5.902-2-7 0-.242-.012-.478-.035-.71L5.164 14zM13 6c0-.063-.001-.125-.004-.187L7.962 11H13V6zM4 3c.125 0 .25.013.375.037L3.187 4.225A5.002 5.002 0 0 0 3 6c0 1.098-.5 6-2 7h9.188L9.188 12H3c0-1.1.5-6 2-7 .52-.347 1.076-.583 1.64-.672L4 3zM11.953 2.902A5.002 5.002 0 0 0 8.005 1a5 5 0 0 0-4.005 4.901 1 1 0 1 0 1.99 0A3.998 3.998 0 0 1 8 3c.89 0 1.7.29 2.348.783L11.953 2.902zM10 15a2 2 0 1 1-4 0h4z"/>
                            </svg>
                            <p class="mb-0 small">No notifications yet</p>
                        </li>
                    <?php endif; ?>
                </div>
            </ul>
        </div>
        <style>
            #notificationsDropdownWrapper .no-caret::after {
                display: none !important;
            }
            #notificationsDropdownWrapper .bg-unread {
                background-color: #f8fbff;
            }
            #notificationsDropdownWrapper .bg-unread:hover {
                background-color: #f0f5ff;
            }
            #bellDropdown:hover svg {
                transform: scale(1.1);
            }
        </style>
        <?php
    }
}
?>