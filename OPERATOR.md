# Host-only notes — contains the solution

## Intended weakness

The upload validator blocks only the exact lowercase final extension `php`. The completion check recognizes that extension without regard to case. Intercept an upload in Burp Repeater and change the multipart filename from `example.php` to `example.pHp` or `example.PHP`. Keep the session cookie and CSRF field from the captured request. You can also rename a file locally and upload it through the browser.

A `.php` upload returns HTTP 422 without a flag. A `.pHp` upload returns HTTP 200 with `status: solved` and the private flag. A normal file returns HTTP 200 with `status: accepted` and no flag. PHP content is not evaluated or required; the lesson is the filename validation mismatch.

The browser performs no extension blocking, so the vulnerability remains visible in server behavior. Double extensions ending in `.php` are blocked. A filename ending in `.php.txt` is accepted as an ordinary file and does not win.

## Verification

From the project folder:

```powershell
node tests/upload_test.mjs
```

The test requires Node.js 20+ and PHP 8.1+. It starts a temporary local PHP server, creates private state outside the web root, exercises actual multipart uploads, checks the flag is absent from initial HTML and ordinary/rejected responses, verifies persistence across sessions and a server restart, checks uploads are inert, and cleans up its own temporary files. Set the `PHP_BINARY` environment variable if PHP is not on PATH.
