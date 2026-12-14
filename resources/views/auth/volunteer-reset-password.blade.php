<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Volunteer Password — Disaster Relief</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f4f7fb; color: #172033; margin: 0; padding: 24px; display: flex; min-height: 100vh; align-items: center; justify-content: center; box-sizing: border-box; }
        .card { width: 100%; max-width: 440px; background: #ffffff; border: 1px solid #d8dee8; border-radius: 16px; padding: 28px; box-shadow: 0 12px 30px rgba(23, 32, 51, 0.08); }
        h1 { font-size: 20px; margin: 0 0 8px; }
        p.sub { font-size: 13px; color: #5b6475; margin: 0 0 20px; line-height: 1.45; }
        label { display: block; font-size: 12px; font-weight: 600; margin-bottom: 6px; color: #172033; }
        input { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 14px; margin-bottom: 14px; }
        input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15); }
        input[readonly] { background: #f8fafc; color: #475569; }
        .hint { font-size: 12px; color: #5b6475; margin: -8px 0 14px; }
        button { width: 100%; background: #2563eb; color: #ffffff; border: 0; border-radius: 10px; padding: 12px; font-size: 14px; font-weight: 600; cursor: pointer; }
        button:disabled { opacity: 0.65; cursor: not-allowed; }
        .alert { padding: 12px; border-radius: 10px; font-size: 13px; margin-bottom: 16px; display: none; line-height: 1.45; }
        .alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
        .alert-success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
    </style>
</head>
<body>
<div class="card">
    <h1>Reset Volunteer Password</h1>
    <p class="sub">Enter a new password for your Disaster Relief Volunteer mobile account.</p>

    <div id="errorBox" class="alert alert-error"></div>
    <div id="successBox" class="alert alert-success"></div>

    <form id="resetForm">
        <input type="hidden" id="tokenInput" name="token" value="{{ $token }}">

        <label for="emailInput">Registered Email</label>
        <input id="emailInput" name="email" type="email" value="{{ $email }}" required autocomplete="email">

        <label for="passwordInput">New Password</label>
        <input id="passwordInput" name="password" type="password" required minlength="8" autocomplete="new-password" placeholder="Minimum 8 chars with letters &amp; numbers">

        <label for="confirmInput">Confirm New Password</label>
        <input id="confirmInput" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" placeholder="Re-enter new password">
        <p class="hint">Must be at least 8 characters and include both letters and numbers.</p>

        <button id="submitBtn" type="submit">Update Password</button>
    </form>
</div>

<script>
(function () {
    var form = document.getElementById('resetForm');
    var errorBox = document.getElementById('errorBox');
    var successBox = document.getElementById('successBox');
    var submitBtn = document.getElementById('submitBtn');

    function showError(msg) {
        errorBox.textContent = msg;
        errorBox.style.display = 'block';
        successBox.style.display = 'none';
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        errorBox.style.display = 'none';
        successBox.style.display = 'none';

        var payload = {
            token: document.getElementById('tokenInput').value.trim(),
            email: document.getElementById('emailInput').value.trim(),
            password: document.getElementById('passwordInput').value,
            password_confirmation: document.getElementById('confirmInput').value
        };

        if (!payload.token) {
            showError('Password reset token is missing from the link.');
            return;
        }

        submitBtn.disabled = true;
        submitBtn.textContent = 'Updating...';

        try {
            var res = await fetch('/api/volunteer/reset-password', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            });
            var data = await res.json().catch(function () { return null; });

            if (!res.ok || (data && data.success === false)) {
                var firstFieldErr = data && data.errors ? Object.values(data.errors)[0] : null;
                var msg = (Array.isArray(firstFieldErr) ? firstFieldErr[0] : null)
                    || (data && data.message)
                    || 'Unable to reset password. Request a new link from the Volunteer app.';
                showError(msg);
                return;
            }

            form.style.display = 'none';
            successBox.textContent = (data && data.message ? data.message : 'Password has been reset successfully.') + ' You can now return to the Android Volunteer app and sign in.';
            successBox.style.display = 'block';
        } catch (err) {
            showError('Network error while contacting server. Please try again.');
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Update Password';
        }
    });
})();
</script>
</body>
</html>
