<?php
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/../db.php';

$stmt = $pdo->prepare(
    'SELECT u.user_id, u.user_fname, u.user_lname, u.user_midInit, u.birth_date, u.gender,
            u.email, u.user_type, u.user_brgy, u.user_municipality, u.user_province,
            ls.libstaff_id, ls.hire_date, ls.duty_schedule, ls.username, ls.assigned_counter
     FROM user u
     JOIN library_staff ls ON ls.user_id = u.user_id
     WHERE u.user_id = ?'
);
$stmt->execute([$_SESSION['user_id']]);
$profile = $stmt->fetch();

if (!$profile) {
    session_destroy();
    header('Location: login.php');
    exit;
}

function profileText(array $profile, string $key, string $fallback = 'Not provided'): string
{
    $value = trim((string) ($profile[$key] ?? ''));
    return $value !== '' ? $value : $fallback;
}

function profileDate(array $profile, string $key): string
{
    $value = trim((string) ($profile[$key] ?? ''));
    if ($value === '') {
        return 'Not provided';
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date ? $date->format('F j, Y') : $value;
}

$middleInitial = trim((string) ($profile['user_midInit'] ?? ''));
$fullName = trim(
    $profile['user_fname'] . ' ' .
    ($middleInitial !== '' ? $middleInitial . '. ' : '') .
    $profile['user_lname']
);

$addressParts = array_filter([
    trim((string) ($profile['user_brgy'] ?? '')),
    trim((string) ($profile['user_municipality'] ?? '')),
    trim((string) ($profile['user_province'] ?? '')),
]);
$address = $addressParts ? implode(', ', $addressParts) : 'Not provided';

$pageTitle = 'My Profile';
$pageStyles = ['profile.css'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/lib/head.php'; ?>
</head>
<body>

<?php require __DIR__ . '/lib/header.php'; ?>

<main class="page-container profile-page">
    <section class="card profile-card">
        <div class="profile-header">
            <img class="profile-avatar" src="../assets/profile.jpg" alt="">
            <div>
                <p class="profile-kicker">Staff Profile</p>
                <h2 class="page-title"><?php echo htmlspecialchars($fullName); ?></h2>
                <span class="profile-role"><?php echo htmlspecialchars(profileText($profile, 'user_type')); ?></span>
            </div>
        </div>

        <div class="profile-grid">
            <div class="profile-section">
                <h3>Account Details</h3>
                <dl class="profile-details">
                    <div><dt>Staff ID</dt><dd><?php echo htmlspecialchars(profileText($profile, 'libstaff_id')); ?></dd></div>
                    <div><dt>Username</dt><dd><?php echo htmlspecialchars(profileText($profile, 'username')); ?></dd></div>
                    <div><dt>Email</dt><dd><?php echo htmlspecialchars(profileText($profile, 'email')); ?></dd></div>
                    <div><dt>Role</dt><dd><?php echo htmlspecialchars(profileText($profile, 'user_type')); ?></dd></div>
                </dl>
            </div>

            <div class="profile-section">
                <h3>Personal Information</h3>
                <dl class="profile-details">
                    <div><dt>Birth Date</dt><dd><?php echo htmlspecialchars(profileDate($profile, 'birth_date')); ?></dd></div>
                    <div><dt>Gender</dt><dd><?php echo htmlspecialchars(profileText($profile, 'gender')); ?></dd></div>
                    <div><dt>Address</dt><dd><?php echo htmlspecialchars($address); ?></dd></div>
                </dl>
            </div>

            <div class="profile-section">
                <h3>Work Information</h3>
                <dl class="profile-details">
                    <div><dt>Hire Date</dt><dd><?php echo htmlspecialchars(profileDate($profile, 'hire_date')); ?></dd></div>
                    <div><dt>Duty Schedule</dt><dd><?php echo htmlspecialchars(profileText($profile, 'duty_schedule')); ?></dd></div>
                    <div><dt>Assigned Counter</dt><dd><?php echo htmlspecialchars(profileText($profile, 'assigned_counter')); ?></dd></div>
                </dl>
            </div>
        </div>
    </section>
</main>

</body>
</html>
