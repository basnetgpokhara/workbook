<?php
/**
 * My Profile — self-service photo & signature upload for the logged-in user.
 * Teachers can upload their own signature (prints on their lesson plans);
 * admins manage the principal signature via School Settings.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me = current_user();
$isTeacher = $me['role_slug'] === 'teacher';
$page_title = 'My Profile';
$active = 'profile';

// Teacher record (signature lives on the teacher row).
$teacher = null;
if ($isTeacher) {
    $teacher = current_teacher();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $error = '';
    $saved = '';

    // Photo upload (all roles) — COALESCE keeps the current photo when none uploaded.
    if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        [$ok, $res] = upload_file($_FILES['photo'], PHOTO_UPLOAD_DIR, ALLOWED_PHOTO_EXTENSIONS, MAX_UPLOAD_SIZE);
        if ($ok) {
            db()->prepare("UPDATE users SET photo = COALESCE(?, photo) WHERE id = ?")->execute([$res, $me['id']]);
            $_SESSION['user']['photo'] = $res; // update avatar immediately
            $saved = 'Profile photo updated.';
        } else {
            $error = $res;
        }
    }

    // Signature upload (teachers only).
    if ($isTeacher && $teacher) {
        if (!empty($_FILES['signature']['name']) && $_FILES['signature']['error'] === UPLOAD_ERR_OK) {
            [$ok, $res] = upload_file($_FILES['signature'], PHOTO_UPLOAD_DIR, ALLOWED_PHOTO_EXTENSIONS, MAX_UPLOAD_SIZE);
            if ($ok) {
                db()->prepare("UPDATE teachers SET signature = COALESCE(?, signature) WHERE id = ?")->execute([$res, $teacher['id']]);
                $saved = ($saved ? $saved . ' ' : '') . 'Signature updated.';
            } else {
                $error = $res;
            }
        }
    }

    if ($saved) { flash_set('success', $saved); }
    if ($error) { flash_set('error', $error); }
    redirect('/auth/my-profile.php');
}

require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body p-4">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <?php if (!empty($me['photo'])): ?>
                        <img src="<?= e(url('/uploads/photos/' . rawurlencode($me['photo']))) ?>" class="rounded-circle" width="64" height="64" style="object-fit:cover;" alt="">
                    <?php else: ?>
                        <span class="d-inline-flex align-items-center justify-content-center rounded-circle text-white" style="width:64px;height:64px;background:var(--brand-gradient);"><i class="fas fa-user fa-lg"></i></span>
                    <?php endif; ?>
                    <div>
                        <h5 class="mb-0"><?= e($me['name']) ?></h5>
                        <div class="text-muted small"><?= e($me['email']) ?></div>
                        <div class="mt-1"><?= status_badge($me['status']) ?></div>
                    </div>
                </div>

                <form method="post" enctype="multipart/form-data" class="mb-0">
                    <?= csrf_field() ?>
                    <div class="mb-4">
                        <label class="form-label">Profile Photo</label>
                        <input type="file" name="photo" class="form-control" accept="image/*">
                        <div class="form-text">Shown next to your name. Leave empty to keep the current photo.</div>
                    </div>

                    <?php if ($isTeacher): ?>
                        <hr>
                        <h6 class="fw-semibold mb-2 d-flex align-items-center gap-2"><span class="head-ico soft-primary"><i class="fas fa-pen-nib"></i></span>Your Signature</h6>
                        <?php if ($teacher && $teacher['signature']): ?>
                            <div class="mb-2">
                                <img src="<?= e(url('/uploads/photos/' . rawurlencode($teacher['signature']))) ?>" style="max-height:72px; background:var(--surface-2); border:1px solid var(--border); border-radius:.5rem; padding:.25rem;" alt="Your signature">
                            </div>
                        <?php endif; ?>
                        <div class="mb-4">
                            <input type="file" name="signature" class="form-control" accept="image/*">
                            <div class="form-text">Upload your handwritten signature (PNG with transparent background works best). It is printed on every lesson plan you submit. Leave empty to keep the current one.</div>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-floppy-disk me-2"></i>Save profile</button>
                </form>
            </div>
        </div>

        <div class="text-muted small text-center mt-3">
            <?php if ($isTeacher): ?>
                Signatures also appear in the printed workbook (single lesson or Print All).
            <?php else: ?>
                The principal signature is managed under <a href="<?= url('/settings.php') ?>">School Settings</a>.
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
