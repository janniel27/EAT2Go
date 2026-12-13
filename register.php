<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$returnTo = safe_return_to((string)($_GET['return_to'] ?? $_POST['return_to'] ?? ''));
if (current_user()) {
    $user = current_user();
    header('Location: ' . (($user['role'] ?? '') === 'Customer'
        ? ($returnTo ?? 'index.html?launch=1#store-dashboard')
        : 'dashboard.php'));
    exit;
}
$error = '';
$role = (string)($_GET['role'] ?? $_POST['role'] ?? 'Customer');
if ($returnTo) $role = 'Customer';
$allowedRoles = ['Customer', 'Delivery Rider', 'Store Staff'];
$inputRole = (string)($_GET['role'] ?? $_POST['role'] ?? 'Customer');
if (in_array($inputRole, ['Store', 'Staff'], true)) $inputRole = 'Store Staff';
if (!in_array($inputRole, $allowedRoles, true)) $inputRole = 'Customer';
$role = $inputRole;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Your session expired. Refresh the page and try again.';
    } else {
        $name = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $returnTo = safe_return_to((string)($_POST['return_to'] ?? ''));
        $selectedRole = $returnTo ? 'Customer' : (string)($_POST['role'] ?? 'Customer');
        if (in_array($selectedRole, ['Store', 'Staff'], true)) $selectedRole = 'Store Staff';
        if (!in_array($selectedRole, $allowedRoles, true)) $selectedRole = 'Customer';
        $dbRole = $selectedRole === 'Store Staff' ? 'Store' : $selectedRole;
        $storeNameInput = $dbRole === 'Store' ? $name : '';
        $storeAddressInput = $dbRole === 'Store' ? $address : '';

        if ($name === '' || mb_strlen($name) > 120) {
            $error = $dbRole === 'Store' ? 'Please enter your store/restaurant name (maximum 120 characters).' : 'Please enter your full name (maximum 120 characters).';
        }
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Please enter a valid email address.';
        elseif ($phone === '' || mb_strlen($phone) > 30) $error = 'Please enter a contact number (maximum 30 characters).';
        elseif ($dbRole === 'Store' && ($address === '' || mb_strlen($address) > 255)) $error = 'Enter your store address (maximum 255 characters).';
        elseif ($dbRole === 'Customer' && mb_strlen($address) > 255) $error = 'Delivery address must be 255 characters or fewer.';
        elseif (strlen($password) < 8) $error = 'Password must contain at least 8 characters.';
        elseif ($password !== $confirm) $error = 'The passwords do not match.';
        else {
            $pdo = null;
            try {
                $pdo = db();
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('INSERT INTO users (full_name,email,password_hash,role,provider) VALUES (:name,:email,:hash,:role,\'local\')');
                $stmt->execute(['name'=>$name, 'email'=>$email, 'hash'=>password_hash($password, PASSWORD_DEFAULT), 'role'=>$dbRole]);
                $userId = (int)$pdo->lastInsertId();
                $newUser = [
                    'id' => $userId,
                    'full_name' => $name,
                    'email' => $email,
                    'role' => $dbRole,
                    'store_name' => $storeNameInput,
                    'store_address' => $storeAddressInput,
                    'provider' => 'local',
                ];
                sync_role_profile($newUser);
                if ($dbRole === 'Customer') {
                    $updateCustomer = $pdo->prepare('UPDATE customer SET phone=:phone,address=:address WHERE user_id=:user_id');
                    $updateCustomer->execute([
                        'phone' => $phone,
                        'address' => $address !== '' ? $address : null,
                        'user_id' => $userId,
                    ]);
                    create_customer_welcome_notification($pdo, $userId);
                } elseif ($dbRole === 'Store') {
                    $storeQuery = $pdo->prepare('SELECT restaurant_id FROM restaurant WHERE owner_user_id=:user_id LIMIT 1');
                    $storeQuery->execute(['user_id' => $userId]);
                    $restaurantId = (int)$storeQuery->fetchColumn();
                    if ($restaurantId < 1) {
                        throw new RuntimeException('The store profile could not be linked to the new account.');
                    }
                    $pendingStore = $pdo->prepare(
                        'UPDATE restaurant SET admin_approved=0,contact_number=:phone WHERE restaurant_id=:restaurant_id'
                    );
                    $pendingStore->execute(['phone' => $phone, 'restaurant_id' => $restaurantId]);
                }
                $pdo->commit();

                if ($dbRole === 'Store') {
                    $_SESSION['auth_notice'] = 'Your store account has been created and is waiting for admin approval. You can log in after it is approved.';
                    header('Location: login.php?role=Store');
                    exit;
                }

                session_regenerate_id(true);
                $_SESSION['user'] = $newUser;
                set_remember_session_cookie(true);
                header('Location: ' . ($dbRole === 'Customer'
                    ? ($returnTo ?? 'index.html?launch=1#store-dashboard')
                    : 'dashboard.php'));
                exit;
            } catch (PDOException $ex) {
                if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
                $error = $ex->getCode() === '23000' ? 'An account with this email already exists. Please log in.' : 'Could not create your account. Check that the database was imported correctly.';
            } catch (Throwable $ex) {
                if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
                error_log('EAT2Go account registration failed: ' . $ex->getMessage());
                $error = 'Could not create your account. Please try again or contact support.';
            }
        }
    }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#F28C28"><title>Create account — EAT2Go</title><link rel="stylesheet" href="auth.css?v=20261203-thin-input-focus"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
</head><body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="auth-wrap"><main class="auth-panel" id="main-content">
<a class="brand" href="index.html" aria-label="EAT2Go home"><img class="brand-logo" src="assets/eat2go-logo.png" alt="EAT2Go"></a>
<p class="eyebrow">JOIN EAT2GO</p><h1>Create your account</h1><p class="subtitle">Sign up to get started with your EAT2Go experience.</p>
<?php if ($error !== ''): ?><div class="message" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="register.php" autocomplete="on">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="return_to" value="<?= e($returnTo ?? '') ?>">
<fieldset class="field role-field">
<legend>Choose your role</legend>
<details class="role-picker" id="role-picker">
<summary aria-label="Choose your role">
<span class="role-picker-icon" aria-hidden="true" id="role-picker-icon"><?= $role === 'Customer' ? '🍽️' : ($role === 'Delivery Rider' ? '🛵' : '🏪') ?></span>
<span class="role-picker-copy"><strong id="role-picker-selected"><?= e($role) ?></strong><small id="role-picker-description"><?= $role === 'Customer' ? 'Order meals from local stores' : ($role === 'Delivery Rider' ? 'Deliver orders to customers' : 'Manage your restaurant') ?></small></span>
<span class="role-picker-chevron" aria-hidden="true">⌄</span>
</summary>
<div class="role-picker-options" role="radiogroup" aria-label="Choose your role">
<label class="role-picker-option"><span class="role-picker-option-icon" aria-hidden="true">🍽️</span><span class="role-picker-option-copy"><strong>Customer</strong><small>Order meals from local stores</small></span><input type="radio" name="role" value="Customer" data-description="Order meals from local stores" data-icon="🍽️" <?= $role === 'Customer' ? 'checked' : '' ?>></label>
<label class="role-picker-option"><span class="role-picker-option-icon" aria-hidden="true">🛵</span><span class="role-picker-option-copy"><strong>Delivery Rider</strong><small>Deliver orders to customers</small></span><input type="radio" name="role" value="Delivery Rider" data-description="Deliver orders to customers" data-icon="🛵" <?= $role === 'Delivery Rider' ? 'checked' : '' ?>></label>
<label class="role-picker-option"><span class="role-picker-option-icon" aria-hidden="true">🏪</span><span class="role-picker-option-copy"><strong>Store Staff</strong><small>Manage your restaurant</small></span><input type="radio" name="role" value="Store Staff" data-description="Manage your restaurant" data-icon="🏪" <?= $role === 'Store Staff' ? 'checked' : '' ?>></label>
</div>
</details>
</fieldset>
<label class="field"><span id="name_label"><?= $role === 'Store Staff' ? 'Store / Restaurant Name' : 'Full name' ?></span> <input id="full_name" name="full_name" required maxlength="120" autocomplete="name" placeholder="<?= $role === 'Store Staff' ? 'e.g. Lianga Coffee Bar &amp; Grill' : 'Enter your full name' ?>" value="<?= e((string)($_POST['full_name'] ?? '')) ?>"></label>
<label class="field">Email address<input name="email" type="email" required autocomplete="email" value="<?= e((string)($_POST['email'] ?? '')) ?>"></label>
<label class="field">Contact number<input name="phone" type="tel" required maxlength="30" autocomplete="tel" value="<?= e((string)($_POST['phone'] ?? '')) ?>"></label>
<label class="field" id="account-address-field" <?= in_array($role, ['Customer', 'Store Staff'], true) ? '' : 'hidden' ?>>
<span id="account-address-label"><?= $role === 'Store Staff' ? 'Store address' : 'Delivery address' ?></span>
<span class="optional-field-label" id="account-address-optional" <?= $role === 'Customer' ? '' : 'hidden' ?>>(optional)</span>
<input id="account-address" name="address" type="text" maxlength="255" autocomplete="street-address" <?= $role === 'Store Staff' ? 'required' : '' ?> placeholder="<?= $role === 'Store Staff' ? 'Street, barangay, municipality' : 'House number, street, barangay, municipality' ?>" value="<?= e((string)($_POST['address'] ?? '')) ?>">
</label>
<label class="field">Password<span class="password-control"><input id="register-password" name="password" type="password" required minlength="8" autocomplete="new-password" placeholder="At least 8 characters"><button type="button" class="password-toggle" data-password-toggle="register-password" aria-label="Show password" aria-controls="register-password" aria-pressed="false" title="Show password"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path class="password-eye-slash" d="m3 3 18 18"></path></svg></button></span></label>
<label class="field">Confirm password<span class="password-control"><input id="register-confirm-password" name="confirm_password" type="password" required minlength="8" autocomplete="new-password"><button type="button" class="password-toggle" data-password-toggle="register-confirm-password" aria-label="Show password" aria-controls="register-confirm-password" aria-pressed="false" title="Show password"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path class="password-eye-slash" d="m3 3 18 18"></path></svg></button></span></label>
<button class="primary" type="submit">Create account</button></form>
<p class="switch">Already have an account? <a href="login.php?role=<?= urlencode($role) ?><?= $returnTo ? '&amp;return_to=' . rawurlencode($returnTo) : '' ?>">Log in</a></p>
<p class="small-note">Use a unique password. This local demo stores password hashes, not plain-text passwords.</p>
</main><aside class="auth-art" aria-hidden="true"><div class="art-food">🍔</div><div class="art-caption">Good food.<br><strong>Good mood.</strong></div></aside></div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous" defer></script>
<script>
const rolePicker = document.getElementById('role-picker');
const rolePickerSummary = rolePicker ? rolePicker.querySelector('summary') : null;
const roleOptions = document.querySelectorAll('.role-picker input[name="role"]');
const rolePickerLabel = document.getElementById('role-picker-selected');
const rolePickerDescription = document.getElementById('role-picker-description');
const rolePickerIcon = document.getElementById('role-picker-icon');
const nameLabel = document.getElementById('name_label');
const fullNameInput = document.getElementById('full_name');
const accountAddressField = document.getElementById('account-address-field');
const accountAddressLabel = document.getElementById('account-address-label');
const accountAddressOptional = document.getElementById('account-address-optional');
const accountAddressInput = document.getElementById('account-address');

function updateFormForRole() {
    const selectedRole = document.querySelector('.role-picker input[name="role"]:checked');
    if (!selectedRole || !nameLabel || !fullNameInput) return;
    const isStore = selectedRole.value === 'Store Staff';
    const isCustomer = selectedRole.value === 'Customer';
    if (rolePickerLabel) rolePickerLabel.textContent = selectedRole.value;
    if (rolePickerDescription) rolePickerDescription.textContent = selectedRole.dataset.description;
    if (rolePickerIcon) rolePickerIcon.textContent = selectedRole.dataset.icon;
    if (accountAddressField) accountAddressField.hidden = !isCustomer && !isStore;
    if (accountAddressLabel) accountAddressLabel.textContent = isStore ? 'Store address' : 'Delivery address';
    if (accountAddressOptional) accountAddressOptional.hidden = !isCustomer;
    if (accountAddressInput) {
        accountAddressInput.required = isStore;
        accountAddressInput.placeholder = isStore ? 'Street, barangay, municipality' : 'House number, street, barangay, municipality';
    }
    nameLabel.textContent = isStore ? 'Store / Restaurant Name' : 'Full name';
    fullNameInput.placeholder = isStore ? 'e.g. Lianga Coffee Bar & Grill' : 'Enter your full name';
}

roleOptions.forEach(option => option.addEventListener('change', () => {
    updateFormForRole();
    if (rolePicker) rolePicker.open = false;
    if (rolePickerSummary) rolePickerSummary.focus();
}));
updateFormForRole();
</script>
<script src="auth.js?v=20261203-password-eye-toggle" defer></script>
</body></html>
