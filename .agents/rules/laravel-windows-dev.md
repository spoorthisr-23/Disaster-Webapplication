# Laravel Windows Dev & Testing Rules

- **Host PHP 8.5 Binary**: Default PATH lacks PHP >= 8.3; invoke Laravel CLI/tests on this machine with `& "C:\Users\Spoorthi S R\.config\herd-lite\bin\php.exe" ...`.
- **Local Dev Server**: Set `PHP_CLI_SERVER_WORKERS=4` in `.env` when running `php artisan serve --no-reload` (or run `php -S 127.0.0.1:8000 server.php`), and restart any running server after editing `server.php` or `.env`.
- **PowerShell HTTP Error Visibility**: On Windows PowerShell 5.1, `Invoke-RestMethod` hides 4xx/5xx JSON bodies behind generic `WebException` messages; wrap verification calls (and user-facing PowerShell test snippets) in `try/catch` reading `$_.ErrorDetails.Message` or the response stream so Laravel validation/expiry messages are printed clearly.
- **Short-TTL Token Verification Order**: When providing manual or scripted verification snippets for short-lived rotating tokens (e.g., the 60s dynamic Camp QR where an open browser tab auto-rotates and revokes old tokens), register/authenticate the caller *first* and generate or copy the short-TTL token *last* immediately before `/preview` and `/check-in`.
- **PHPUnit Multi-Token Sanctum Tests**: When switching `withToken(...)` users within a single feature test method, call `$this->app['auth']->forgetGuards()` between requests so Sanctum does not reuse the cached user from the previous request.
- **IDE Static Analysis**: Use `Carbon\CarbonInterface` for date/time parameters receiving `now()` or Eloquent datetime casts, and omit redundant model typehints inside Eloquent `Collection::map(...)` closures.
