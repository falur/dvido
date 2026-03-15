<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VK Authorization</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; background: #f5f5f5; }
        .card { background: white; border-radius: 12px; padding: 32px; max-width: 400px; text-align: center; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .spinner { border: 3px solid #f3f3f3; border-top: 3px solid #3498db; border-radius: 50%; width: 32px; height: 32px; animation: spin 1s linear infinite; margin: 16px auto; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        .success { color: #27ae60; }
        .error { color: #e74c3c; }
        h2 { margin: 0 0 12px; }
        p { color: #666; margin: 8px 0; }
    </style>
</head>
<body>
    <div class="card">
        <div id="loading">
            <h2>⏳ Авторизация...</h2>
            <div class="spinner"></div>
            <p>Подождите, сохраняем данные...</p>
        </div>
        <div id="success" style="display:none">
            <h2 class="success">✅ Готово!</h2>
            <p>Авторизация прошла успешно.<br>Вернитесь в Telegram — аудио уже скачивается.</p>
        </div>
        <div id="error" style="display:none">
            <h2 class="error">❌ Ошибка</h2>
            <p id="error-msg"></p>
        </div>
    </div>
    <script>
        (function() {
            var hash = window.location.hash.substring(1);
            var params = new URLSearchParams(hash);

            var accessToken = params.get('access_token');
            var state = params.get('state');
            var error = params.get('error');

            function show(id) {
                document.getElementById('loading').style.display = 'none';
                document.getElementById('success').style.display = 'none';
                document.getElementById('error').style.display = 'none';
                document.getElementById(id).style.display = 'block';
            }

            function showError(msg) {
                document.getElementById('error-msg').textContent = msg;
                show('error');
            }

            if (error) {
                showError('VK denied access: ' + (params.get('error_description') || error));
                return;
            }

            if (!accessToken || !state) {
                showError('Missing authorization data. Please try again.');
                return;
            }

            fetch('/api/vk/token', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ access_token: accessToken, state: state })
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    show('success');
                } else {
                    showError(data.error || 'Unknown error');
                }
            })
            .catch(function(e) {
                showError('Network error. Please try again.');
            });

            // Clear token from URL for security
            if (window.history.replaceState) {
                window.history.replaceState(null, '', window.location.pathname);
            }
        })();
    </script>
</body>
</html>
