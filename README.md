# Dropzone upload challenge

A dependency-free PHP / Burp Suite CTF lab. Ordinary files are accepted; a PHP filename bypass reveals a flag. Uploaded content is never executed.

## Run with XAMPP

1. Start Apache in the XAMPP Control Panel.
2. Open **http://localhost/Burpsuite_challenge/**.
3. Upload files, intercept the multipart request with Burp Suite, and investigate the filename filter.

Requires PHP 8.1 or newer. No database, Composer, or npm setup is needed. For a standalone local server, run:

```powershell
C:\xampp\php\php.exe -d display_errors=0 -d display_startup_errors=0 -S 127.0.0.1:8080 -t .
```

Then visit http://127.0.0.1:8080/. The built-in PHP server is for local development; it does not enforce `.htaccess` rules, so use Apache for a hosted challenge.

## Flag storage

The actual flag is **not embedded in source code, the initial HTML, JavaScript, CSS, or a public file**. On the first successful bypass, PHP creates a cryptographically random flag and writes it to `flag.secret` in a private directory under the operating system's temporary directory. Accepted uploads are stored there as random `.bin` filenames. This directory must be outside Apache's document root; the application checks this before accepting uploads.

The generated flag remains stable across sessions and server restarts while that file exists. Temporary-directory cleanup can remove it. For long-running hosting, set `DROPZONE_STATE_DIR` to a persistent, private directory outside the document root, writable by Apache's service account. On Windows, restrict its NTFS permissions to that account and the administrator; PHP's POSIX file modes are not a substitute for Windows ACLs.

Optionally set `DROPZONE_FLAG` in the PHP server process environment **before the first solve** to use your own flag. Do not put it in this repository or a public `.env` file. The persisted flag takes precedence after initialization. Stop the server and remove only the private `flag.secret` file to generate a new flag at the next solve.

Players receive the flag only in a successful bypass response. Anyone with access to the server's private files or administrator account can read it; source-code hiding cannot protect a secret from the server owner.

## Hosting notes

- This is an intentionally vulnerable training filter. Host it as an isolated lab.
- PHP's `upload_max_filesize` and `post_max_size` may lower the app's 10 MB limit. Set `upload_max_filesize = 10M` and `post_max_size = 12M` in the active `php.ini`, then restart Apache if you want the full limit.
- There is no content or MIME allowlist. Empty files, extensionless files, and all nonblocked extensions are accepted within the size limits.
- Uploads cannot be downloaded or executed through this app. No PHP shell or payload is needed to solve it.
- Private uploads persist until the host removes them. Periodically clear the private `uploads` directory or use a disk quota for a shared lab.
- Keep operator documentation, tests, and repository metadata out of a public deployment. Apache `.htaccess` files deny access to the included operator files.

See `OPERATOR.md` locally for the intended solution and test command. Do not give that file to players.
